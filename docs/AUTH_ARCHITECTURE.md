# Authentication & Authorization

Status: **Implemented in Phase 03** (2026-12-03). Plan: [IMPLEMENTATION/PHASE_03_PLAN.md](IMPLEMENTATION/PHASE_03_PLAN.md). Decisions P3-D1 … P3-D7: [IMPLEMENTATION/PHASE_03_PLANNING_LOG.md](IMPLEMENTATION/PHASE_03_PLANNING_LOG.md).

## 1. Who signs in where

| Who | Where | How |
|---|---|---|
| Store admins (staff) | store host, `/admin` SPA + `/api/v1/admin/*` | email + password → server session (`STAFFSESSID`) |
| Customers | store host, `/api/v1/customer/*` (storefront pages come later) | email + password → server session (`CUSTSESSID`) |
| Platform super admin (Onboarding app) | platform host, `/api/internal/v1/tenants/{uuid}/staff…` | HMAC-signed server-to-server call + `X-Platform-Actor` (no session, never signs in to a store) |

- There is **no login of any kind on the platform host**: admin and customer routes return 404 there.
- Everything lives in the **store's own database**: accounts, roles, sessions, tokens and the audit log. A session id, user id or token from store A means nothing to store B (the row does not exist there), and sessions are additionally bound to the store's uuid.

## 2. Store admins and customers are fully separate (P3-D6)

| | Store admins | Customers |
|---|---|---|
| Accounts | `staff_users` | `customers` |
| Session cookie | `STAFFSESSID` (ends with the browser session) | `CUSTSESSID` (kept for 30 days) |
| Session table | `staff_sessions` | `customer_sessions` |
| Tokens | `staff_auth_tokens` (invitation, password reset) | `customer_auth_tokens` (password reset, email verification) |
| Rate-limit buckets | `staff.*` | `customer.*` |
| Routes / middleware | `/api/v1/admin` with the staff authenticator only | `/api/v1/customer` with the customer authenticator only |

Consequences (all covered by tests):
- An admin cookie gives nothing on customer routes, and the reverse.
- A staff token is never accepted by a customer endpoint, and the reverse.
- Locking a customer account never locks a store admin.
- The same email can be both a store admin and a customer as two unrelated accounts.

## 3. Request flow

```mermaid
sequenceDiagram
    participant B as Browser (store host)
    participant T as TenantResolution (Phase 02)
    participant C as CSRF (/api/v1)
    participant H as TenantHostOnly
    participant A as Authentication (realm of the route)
    participant R as RequireIdentity
    participant Z as Authorization + RequestPolicy (admin only)
    participant S as Controller → service
    B->>T: Host: alpha.shopify.local
    T->>C: tenant context + lazy tenant DB connection
    C->>H: unsafe method: X-CSRF-Token must match the csrfToken cookie
    H->>A: 404 on the platform host
    A->>R: STAFFSESSID → staff_sessions row (sha256) → active staff user + role + permissions
    R->>Z: route `_permission` ≠ public and no identity → 401 UNAUTHENTICATED
    Z->>S: permission missing → 403 FORBIDDEN
    S-->>B: service re-checks business rules (e.g. last Super Admin)
```

Code: `config/routes.php` (scopes and middleware), `src/Auth/AuthServiceProvider.php` (fresh plugin services per request, per realm), `src/Auth/Authenticator/TenantSessionAuthenticator.php`, `src/Middleware/{TenantHostOnly,RequireIdentity}Middleware.php`, `src/Policy/RequestPolicy.php`.

## 4. Sessions (P3-D1)

- **Store**: `App\Auth\Session\SessionStore` in the tenant DB, one table per realm. The cookie holds 32 random bytes (base64url); the table stores only its SHA-256. Rows exist only for signed-in users.
- **Login** (`LoginService` + controller) creates a **new** session id every time and deletes the browser's previous one (no fixation).
- **Timeouts** (`config/app.php` `Auth.*`):

  | | Idle | Absolute |
  |---|---|---|
  | Staff | 30 min | 12 h |
  | Customer | 24 h | 30 days |

  The idle expiry slides on use, at most one write per minute per session, and never past the absolute expiry.
- **Revocation**:
  - A password reset signs the account out everywhere.
  - A password change signs out every other session.
  - Disabling a store admin or changing their role signs them out everywhere.
  - A disabled account's sessions stop working on the next request.
- **Cookies**:
  - HttpOnly, host-only (no `Domain`), SameSite=Lax, Secure outside development/test.
  - A store's custom domain and its platform subdomain therefore have separate sessions.
- **Clean-up**: expired rows are deleted when met and by an occasional bounded clean-up on login. Cron: `bin/cake tenant sessions-gc --all`.

## 5. CSRF

- `CsrfProtectionMiddleware` (double submit) covers the web scope and, since Phase 03, `/api/v1`: unsafe methods need `X-CSRF-Token` matching the `csrfToken` cookie, otherwise 403 `CSRF_TOKEN_MISMATCH`. Login is protected too.
- The cookie stays HttpOnly. The admin page renders the token into `<meta name="csrf-token">`, and the SPA's API client sends it on POST/PATCH/PUT/DELETE.
- API clients outside the SPA must send the **decoded** cookie value (the cookie header is URL-encoded).
- The signed internal API (`/api/internal`) uses no cookies and is not CSRF-protected.

## 6. Passwords and tokens

- **Hashing**: argon2id (`password_hash`, PHP defaults); rehashed on login when the defaults change. Unknown accounts still run one full verification against a dummy hash, so timing does not reveal registered emails.
- **Password policy**: 12–200 characters, and must not contain the local part of the email (when that is 3+ characters). No composition rules (NIST-style).
- **Tokens** (`App\Auth\TokenService`):
  - 32 random bytes, base64url; only the SHA-256 is stored.
  - Single use: `used_at` is set in the same transaction as the action (`SELECT … FOR UPDATE`), and a failed action (e.g. a weak password) leaves the token usable.
  - A new token invalidates older unused ones of the same purpose.
  - Lifetimes: invitation 72 h, password reset 60 min, email verification 48 h.
- **Links** use the store's primary host and `APP_URL_SCHEME`, with the token in the **URL fragment** (`/admin/reset-password#token=…`): it never reaches server or proxy logs or the `Referer` header. The SPA reads it once and removes it from the address bar and history.

## 7. Abuse protection

| What | Limit | Response |
|---|---|---|
| Login, per account | 5 failures → locked 15 min; every further 5 failures doubles the lock, max 24 h; while locked even the right password fails | 401 `INVALID_CREDENTIALS` (same message for unknown email, wrong password, locked or disabled account) |
| Login, per IP per store per realm | 20 failed attempts / 15 min | 429 `RATE_LIMITED` + `Retry-After` |
| Forgot password | IP 10/h (429); email 3/h (silently no more mail) | always 202 |
| Customer register / resend verification | IP 10/h, email 3/h | 429 |
| Reset / accept invitation / verify email | IP 20 / 15 min | 429 |

- Counters live in the `rate_limit` cache. Keys are SHA-256 of store uuid + bucket + subject, so no raw emails are stored.
- The file engine is per server. **Move `rate_limit` and `tenant_registry` to Redis before running more than one web server.**
- Customers whose email is not verified get 403 `EMAIL_NOT_VERIFIED`, but only after the right password.
- Registration always answers 202 with the same message, also for an existing email (no mail is sent then).

## 8. Roles and permissions (P3-D3, P3-D5, Addendum A P3-D8…P3-D11)

- **Permissions are code** (`App\Auth\Permission::catalog()`, with a label, group and description for the role editor), not data:

  | Code | Allows |
  |---|---|
  | `staff.view`, `staff.manage` | see / manage store admins |
  | `roles.view` | see roles and their permissions |
  | `roles.manage` | create, change, reset and delete roles |
  | `audit.view` | read the audit log |
  | `account.self` | own account (every active admin) |
  | `settings.view`, `settings.manage` | see / change store settings, addresses, storefront status, history (Phase 04; grantable) |
  | `integrations.view`, `integrations.manage` | see / change integrations, replace or remove credentials, run tests (Phase 04; grantable) |
  | `design.view`, `design.manage`, `design.publish` | see and preview / change the draft design, custom themes and logo/favicon / publish and roll back (Phase 05; grantable). The storefront recognises a staff session read-only for previews and the maintenance bypass (`App\Storefront\StaffViewer`) |

- **Reserved permissions**: `staff.view`, `staff.manage`, `roles.view`, `roles.manage` and `audit.view` belong **only** to **Super Admin (Owner)**. `RoleCatalog` and `RoleService` refuse them for any other role (422), and tests enforce it.
- **Only Super Admin (Owner) is built in** (Addendum B, decision P3-D12). It always has every permission and is locked (never edited or deleted). `RoleCatalog` defines it; `RoleCatalog::sync()` (after every tenant migration) keeps it complete.
- **Every other role is created by the Super Admin** in the admin's **Roles** screen (or by the platform super admin from Onboarding's **Store roles** tab, [REGISTRY_CONTRACT.md §12](REGISTRY_CONTRACT.md)): name, optional description and permissions (never the reserved ones). The Super Admin then **assigns it** to store admins on the Store admins screen (invite into the role, or change an admin's role). Rules (`App\Service\Auth\RoleService`):
  - Role names are unique per store; codes are generated (`custom_<name>`).
  - A role can be renamed and its permissions changed at any time; it can be deleted only while no store admin has it (409).
  - Changes apply on the next request of signed-in admins (permissions are read per request); nobody is signed out.
  - Every change is audited: `role.created`, `role.updated`, `role.deleted`, with the permissions added and removed.
- **A new store starts with Super Admin only.** The owner creates roles first, then invites admins into them.
- **Stores created before Addendum B** (decision P3-D13): `sync()` removed the former built-in roles no admin had and turned assigned ones into ordinary roles (same name and permissions).
- **Every admin route declares `_permission`** in its route defaults: a permission code, `authenticated` or `public`.
  - `RequestPolicy` (cakephp/authorization) denies by default.
  - `AuthorizationMiddleware` requires that every request was authorized.
  - `tests/TestCase/Routing/AuthRoutesTest` fails if a route lacks `_permission`.
- **Store-admin rules** live in `StaffAccountService`, so they are shared by the store's admin API and the platform API:
  - nobody changes their own role or status
  - only a Super Admin (or the platform super admin) grants or removes Super Admin
  - the store always keeps at least one non-disabled Super Admin
  - a role change or disable signs the admin out
- **The UI is cosmetic**: the SPA hides "Store admins" without `staff.view`; the API decides.

**Adding a permission in a later phase:**
1. Add the constant and its `catalog()` entry (label, group, description) to `Permission`.
2. Use it as `_permission` on the new routes.
3. Run `bin/cake tenant migrate --all`: Super Admin gets it automatically. Store-created roles do **not**; it appears in the role editor for the Super Admin to grant.
5. Add allowed and denied tests.

Do not add store-admin management permissions to other roles (P3-D5).

## 9. Store owner and platform super admin

- **Owner (P3-D2)**:
  - The signed setup call (`POST /api/internal/v1/tenants/{uuid}/setup`) accepts `{"owner": {"name", "email"}}`. The store gets its first Super Admin as an **invited** account, and an email with a single-use set-password link (72 h). Repeated calls do nothing once a Super Admin exists.
  - No password or hash ever crosses the apps.
  - CLI for older stores or a failed invitation: `bin/cake user invite-owner --tenant <uuid> --email … --name …`.
- **Platform super admin (P3-D5, interim design P3-D7)**:
  - Signed internal APIs for any store: list, invite, change role, disable/enable, resend invitation, roles ([REGISTRY_CONTRACT.md §12](REGISTRY_CONTRACT.md)).
  - Every call carries `X-Platform-Actor` (the Onboarding user id). It is covered by the signature and audited as actor type `platform`.
  - The work runs in `TenantScope` with the same `StaffAccountService` rules.
  - Onboarding shows it as the **Store admins** tab, for its `super-admin` role only.
  - The user will describe a different flow later, so this part is kept self-contained (`Api/Internal/V1/StaffController` + Onboarding `StoreAdminsService`).

## 10. Email

- `App\Mailer\AuthMailer`, templates `templates/email/{html,text}/auth_*`, layout `auth`. Messages: staff invitation (owner wording for the first owner), password reset, email verification, "your password was changed".
- `App\Auth\AuthNotifier` builds the links and sends synchronously; a failure is logged (without the link) and never fails the request. A queue comes with Phase 23.
- **Transport**:
  - `MAIL_TRANSPORT=file` (default, development) writes `.eml` files to `tmp/mail/`: open the newest one to follow invitation and reset links locally.
  - `MAIL_TRANSPORT=smtp` with `SMTP_*` is **required in production**.
  - Tests use Cake's test transport.

## 11. Audit log

`audit_events` in each store database, written by `App\Auth\AuditLogger`:
- **Fields**: actor type and ref, action, target, IP, request id, metadata. Metadata keys that look like secrets are dropped.
- **Behaviour**: append-only. A failed audit write is logged and does not fail the action.
- **Reading**: `GET /api/v1/admin/audit-events` (`audit.view`).
- **Recorded actions**:
  - `staff.login.succeeded|failed|locked|rate_limited` and the same for `customer.login.*`
  - `staff.logout`, `customer.logout`
  - `*.password_reset.requested|completed`, `*.password.changed`
  - `staff.invited`, `staff.invitation_resent`, `staff.invitation_accepted`, `staff.role_changed`, `staff.status_changed`
  - `customer.registered`, `customer.register.duplicate`, `customer.email_verified`

## 12. Not in Phase 03

- MFA and SSO (Phase 25)
- API tokens for POS and mobile (Phases 21/24)
- customer storefront pages
- customer profiles and addresses (Phase 10)
- dealer company users (Phase 10)
- notification queue (Phase 23)

## 13. Phase 06 permissions

`pages.view`, `pages.manage`, `pages.publish`, `media.view`, `media.manage`, `forms.view`, `forms.manage` (groups "Pages and menus", "Media", "Forms" in the role editor). None is reserved: the Super Admin may give them to any role. Staff previews of pages (`/__pages/preview/…`) use the read-only `StaffViewer` like the design previews (Phase 05) and need `pages.view`.

The storefront contact / newsletter forms are not protected by the API's CSRF middleware (no staff session involved): `App\Cms\Forms\FormGuard` provides their CSRF protection ([SECURITY.md](SECURITY.md) §13).
