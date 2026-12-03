# Phase 03 — Implementation Plan: Authentication & Authorization

**Status:** **Approved** by the user 2026-12-03 (rev. 2, incl. the §14 dependencies and §15 defaults). Rev. 2 applies the user's feedback (P3-D5, P3-D6); P3-D7 notes §8a is an interim design.

**Rev. 2 changes:**
- Store-admin auth and customer auth are fully separate: separate cookies, session tables, token tables, rate-limit buckets and routes.
- Only the store's **Super Admin (Owner)** role can manage store admins, and the **platform super admin** can manage store admins of any store through signed internal APIs plus a new Onboarding screen.
**Inputs:**
- `MASTER_REQUIREMENTS.md` §6 and §10
- `phases/PHASE_03_AUTHORIZATION.md`
- Phase 01–02 code
- [PHASE_03_PLANNING_LOG.md](PHASE_03_PLANNING_LOG.md)

**Decisions:**
- P3-D1: server sessions + CSRF
- P3-D2: Owner created by invite email from the setup call
- P3-D3: system roles + staff management
- P3-D4: customer auth as APIs + tests only
- P3-D5: store admins are managed only by the store's Super Admin (Owner) role and by the platform super admin
- P3-D6: admin and customer auth fully separate

---

## 1. Shape of the solution

```mermaid
sequenceDiagram
    participant B as Browser (store host)
    participant T as TenantResolutionMiddleware
    participant C as CSRF (api + web)
    participant A as Authentication (session in tenant DB)
    participant Z as Permission check / policy
    participant S as Service
    B->>T: POST https://alpha.shopify.local/api/v1/admin/staff
    T->>T: tenant = alpha (Phase 02)
    T->>C: X-CSRF-Token header must match csrfToken cookie
    C->>A: STAFFSESSID cookie → session row in tnt_alpha.staff_sessions
    A->>Z: identity = staff user (role → permissions)
    Z-->>B: 401 UNAUTHENTICATED / 403 FORBIDDEN
    Z->>S: allowed → service (also re-checks business rules)
```

Key properties:
- **Everything lives in the tenant database:** users, customers, roles, tokens, sessions and audit events.
  - A session id, user id or token from store A means nothing to store B: the row simply doesn't exist there.
  - On top of that, sessions are bound to the tenant uuid.
- **Logins exist only on store hosts.** On the platform host every auth route returns 404.
- **Two completely separate authentication systems (P3-D6):**

  | | Store admins | Customers |
  |---|---|---|
  | Accounts | `staff_users` | `customers` |
  | Session cookie | `STAFFSESSID` | `CUSTSESSID` |
  | Session table | `staff_sessions` | `customer_sessions` |
  | Tokens | `staff_auth_tokens` | `customer_auth_tokens` |
  | Rate-limit buckets | own | own |
  | Routes | `/api/v1/admin/...` | `/api/v1/customer/...` |

  - A request to an admin route never even opens the customer session, and the reverse is also true. A middleware picks the session by route.
  - A staff token can't be redeemed on a customer endpoint, and the reverse.
  - The same email can be both an admin and a customer of a store, as two unrelated accounts.
- **Store-admin management is restricted (P3-D5):**
  - Inside a store, only the **Super Admin (Owner)** role can see or change store admins: invite, change role, disable, resend invitation, staff audit log.
  - The **platform super admin** (Onboarding app) can do the same for any store, through signed server-to-server APIs. Those actions are audited as actor `platform:<onboarding user id>`.
  - No other store role can see or change store admin accounts. Every admin can still change their own password.
- **No password hashes cross the apps.** The Owner sets their own password through a single-use invitation link.

## 2. Reuse from Phases 01–02

| Component | Reused for |
|---|---|
| `TenantContextHolder`, `TenantAwareTable`, tenant migrations + `tenant migrate`, `TenantMigrator` | all new tables live in `config/Migrations/Tenant`; table classes extend `TenantAwareTable` |
| Signed setup API `POST /api/internal/v1/tenants/{uuid}/setup` | gains an `owner` block → creates the invited Owner (P3-D2) |
| `ApiException`/`ErrorCode`/envelope | new codes below; same envelope |
| `RedactingJsonFormatter` | already redacts password/token/cookie keys; logs carry `tenant_uuid` |
| `idempotency_keys` / HMAC client | unchanged |
| Admin SPA, API client, state views | login/reset/invite/staff screens; client gains CSRF + 401 handling |
| Onboarding `TenantDBCloneService::setupViaEcommerce()` | sends owner name + email in the signed setup call |

## 3. Tenant DB schema (`config/Migrations/Tenant`, first real tenant tables)

| Table | Purpose / key columns |
|---|---|
| `roles` | `id`, `code` UNIQUE, `name`, `description`, `scope` (`store` now; `dealer` reserved for Phase 10), `is_system`, timestamps |
| `role_permissions` | (`role_id` FK CASCADE, `permission` VARCHAR(100)) PK. Synced from code for system roles. |
| `staff_users` | `id`, `uuid` UNIQUE, `email` UNIQUE (normalised lowercase), `name`, `password_hash` NULL (until invitation accepted), `status` (`invited`/`active`/`disabled`), `role_id` FK RESTRICT, `last_login_at`, `password_changed_at`, `failed_logins`, `locked_until`, timestamps |
| `customers` | `id`, `uuid`, `email` UNIQUE, `first_name`, `last_name`, `password_hash`, `status` (`pending_verification`/`active`/`disabled`), `email_verified_at`, `last_login_at`, `failed_logins`, `locked_until`, timestamps. This is the authentication core; Phase 10 extends customers (profiles, addresses, companies). |
| `staff_auth_tokens` | `id`, `staff_user_id` FK CASCADE, `purpose` (`invitation`/`password_reset`), `token_hash` CHAR(64) UNIQUE (SHA-256; the raw token exists only in the email), `expires_at`, `used_at`, `created` |
| `customer_auth_tokens` | same shape with `customer_id`, purposes `password_reset`/`email_verification` |
| `staff_sessions` | `id` VARCHAR(128) PK, `data` BLOB, `expires` INT, `staff_user_id` NULL (for revoke-all), `ip`, `user_agent` (truncated), `created`, `modified`; index on `expires` |
| `customer_sessions` | same shape with `customer_id` |
| `audit_events` | `id`, `occurred_at`, `actor_type` (`staff`/`customer`/`platform`/`system`), `actor_ref` (staff/customer id or Onboarding user id; NULL for anonymous), `action`, `target_type`/`target_id`, `ip`, `request_id`, `metadata` JSON (no secrets), index on (`action`, `occurred_at`). One audit trail; who may read which events is decided by permission. |

- All migrations are reversible and tested migrate → rollback → migrate on `tnt_testalpha`.
- `tenant migrate --all` applies them to alpha, beta, gamma and delta.
- **Role sync:** after tenant migrations run (the `tenant migrate` command and the setup API), an idempotent `RoleCatalog::sync()` upserts the system roles and their permissions from code.

## 4. Permission model (P3-D3)

- **Permissions are defined in code** in `src/Auth/Permission.php` as dotted codes. Phase 03 adds:
  - `staff.view`, `staff.manage`
  - `roles.view`
  - `audit.view`
  - `account.self` (implicit for every active staff user)

  Later phases add their own (`catalog.*`, `orders.*` and so on) and grant them to roles in the same catalog.
- **System roles** seeded from the master list: Super Admin (Owner), Store Administrator, Store Manager, Catalog Manager, Marketing Manager, Sales Manager, Finance Manager, Warehouse Manager, Procurement Manager, Customer Support Agent, Dealer Manager, Content Manager and Fulfilment Manager.
- **Store-admin management permissions are reserved (P3-D5):**
  - `staff.view`, `staff.manage`, `roles.view` and `audit.view` belong **only** to Super Admin (Owner).
  - The role catalog refuses to grant them to any other role. A test fails if any other role ever gets one.
  - Administrator and the manager roles get `account.self` now, plus their module permissions in later phases.
- **Rules enforced in services, not only controllers:**
  - The last active Super Admin can't be removed or disabled.
  - Nobody can change their own role or disable themselves.
  - Only a Super Admin or the platform super admin can grant the Super Admin role.
- **Platform super admin:** not a store user and has no store login. Its actions arrive through the signed internal API (§8a). The ecommerce app trusts the signature plus the Onboarding user id sent with each call, and records that id in the audit log.
- **Enforcement:** `cakephp/authorization`, with a request-level permission check per action plus resource policies (e.g. `StaffUserPolicy`). Every endpoint declares its required permission, and a test fails if any `/api/v1/admin` route is left without one.

## 5. Authentication and sessions (P3-D1)

- **Plugin:** `cakephp/authentication`, with two independent authentication services chosen by route (staff vs customer), each with its own identifier, authenticator and session.
- **Password hashing:**
  - Algorithm: **argon2id** (`password_hash`, PHP defaults).
  - Old hashes are rehashed on login when PHP's defaults change.
  - The response time is the same whether or not the user exists: a dummy hash is checked when the email is unknown.
- **Session storage:** a custom Cake session handler `TenantDatabaseSession` stores sessions in the tenant database, over the Phase 02 tenant connection.
  - Staff sessions go to `staff_sessions` and customer sessions to `customer_sessions`.
  - A `SessionSelectionMiddleware` attaches the right session to the request: staff for `/api/v1/admin/*` and `/admin/*`, customer for `/api/v1/customer/*`, none elsewhere.
  - On a host with no store it refuses to store anything.
- **Session cookies (`STAFFSESSID`, `CUSTSESSID`):**
  - HttpOnly, host-only (no `Domain` attribute), SameSite=Lax, Secure outside dev/test
  - session id regenerated on login, logout and role change
- **Timeouts:**
  - staff: 30 min idle, 12 h absolute
  - customers: 24 h idle, 30 days absolute
- **Revocation:** a password reset or change, a disabled user or a role change deletes that user's other sessions.
- **Session binding:** the session stores the tenant uuid and is rejected if it doesn't match (defence in depth).
- **CSRF:**
  - `CsrfProtectionMiddleware` (double-submit: `csrfToken` cookie + `X-CSRF-Token` header) moves onto the `/api/v1` scope for unsafe methods.
  - The internal signed API stays exempt because it uses no cookies.
  - The SPA reads the cookie and sends the header; login is CSRF-protected too.
- **Activation:**
  - Staff become `active` by accepting an invitation and setting a password.
  - Customers become `active` after email verification. Until then, login returns `EMAIL_NOT_VERIFIED` (new code), and they can request another verification email.

## 6. Abuse protection

| Endpoint | Limits (defaults) | Response |
|---|---|---|
| Login (staff, customer) | per account: 5 failures → 15 min lock (doubles on repeat, max 24 h); per IP per tenant: 20 / 15 min | always the same 401 `INVALID_CREDENTIALS` message; 429 `RATE_LIMITED` + `Retry-After` when limited |
| Forgot password | per email 3 / h, per IP 10 / h | always 202 (no enumeration) |
| Customer register / resend verification | per IP 10 / h, per email 3 / h | 429 when exceeded |
| Invitation accept / reset submit | per IP 20 / 15 min | 429 |

Staff and customer limits use separate buckets: hammering customer login never locks a store admin, and the reverse.

- **Storage:** `RateLimiter` service on a new `rate_limit` cache. It's a file cache now, like the registry cache, and must move to Redis before running more than one web server. Keys are hashed and include the tenant uuid.
- **Tokens:**
  - 32 random bytes, base64url, only the SHA-256 stored, single use (`used_at` set inside a transaction)
  - lifetimes: invitation 72 h, reset 60 min, email verification 48 h
  - asking for a new token invalidates the older unused ones of the same purpose
  - links put the token in the **URL fragment** (`/admin/reset-password#token=…`), so it never reaches server or proxy access logs or the `Referer` header

## 7. Audit events

Recorded events (actor, IP, request id; never passwords or tokens):
- login success, failure and lockout
- logout
- password reset requested and completed
- password changed
- invitation sent, resent and accepted
- staff role changed and status changed
- customer registered, verified and locked

`GET /api/v1/admin/audit-events` requires `audit.view` and is paginated.

## 8. APIs (store host only; all JSON in the standard envelope)

**Staff:** `/api/v1/admin`
| Method | Path | Permission |
|---|---|---|
| POST | `/auth/login` `{email,password}` | public (rate-limited) |
| POST | `/auth/logout` | authenticated |
| GET | `/auth/me` → user, role, permissions | authenticated |
| POST | `/auth/password/forgot` `{email}` → 202 | public |
| POST | `/auth/password/reset` `{token,password}` | public (token) |
| POST | `/auth/invitation/accept` `{token,password,name?}` | public (token) |
| POST | `/auth/password/change` `{current_password,password}` | authenticated |
| GET | `/staff` (paginated, filter by status/role) | `staff.view` (Super Admin only) |
| POST | `/staff` `{email,name,role_code}` → invite | `staff.manage` (Super Admin only) |
| PATCH | `/staff/{uuid}` `{role_code?, status?}` | `staff.manage` + policy |
| POST | `/staff/{uuid}/resend-invitation` | `staff.manage` |
| GET | `/roles` (with permissions) | `roles.view` (Super Admin only) |
| GET | `/audit-events` | `audit.view` (Super Admin only) |

**Customers:** `/api/v1/customer`
| POST | `/auth/register` | public (rate-limited) → 201 + verification email |
|---|---|---|
| POST | `/auth/verify-email` `{token}` | public |
| POST | `/auth/resend-verification` `{email}` → 202 | public |
| POST | `/auth/login`, `/auth/logout`, GET `/auth/me` | |
| POST | `/auth/password/forgot`, `/auth/password/reset` | |

**Internal:** `POST /api/internal/v1/tenants/{uuid}/setup` accepts an optional `{"owner":{"name","email"}}`.
- If the store has no Owner yet, it creates an invited Owner and emails the invitation.
- If an Owner already exists, it does nothing. Retries are idempotent.

### 8a. Platform super admin APIs (P3-D5)

Signed internal APIs. They work only on the platform host, use the same HMAC scheme as the registry push, and never use cookies.

> **Interim design (P3-D7, 2026-12-03):** the user confirmed that this signed server-to-server approach (the platform super admin never logs into the store) is correct for now. The user will explain a different way it should work at a later stage. Keep this part self-contained (internal controller + `EcommerceRegistryClient` calls + Onboarding tab) so it can be replaced without touching store staff/customer auth.

| Method | Path | Purpose |
|---|---|---|
| GET | `/api/internal/v1/tenants/{uuid}/staff` | list a store's admins (no password data) |
| POST | `/api/internal/v1/tenants/{uuid}/staff` `{email,name,role_code}` | invite a store admin (email sent by the store) |
| PATCH | `/api/internal/v1/tenants/{uuid}/staff/{staffUuid}` `{role_code?, status?}` | change role / disable / enable (same service rules, e.g. last Super Admin protected) |
| POST | `/api/internal/v1/tenants/{uuid}/staff/{staffUuid}/resend-invitation` | resend invitation |
| GET | `/api/internal/v1/tenants/{uuid}/roles` | roles for the role picker |

- Every call carries an `X-Platform-Actor` header holding the Onboarding user id. It's covered by the signature, recorded in the audit log, and required.
- The ecommerce app runs the call inside `TenantScope` for that tenant, so the platform host never gets a tenant session.

**New error codes:** `INVALID_CREDENTIALS` (401), `EMAIL_NOT_VERIFIED` (403), `INVALID_TOKEN` (400: expired, used or unknown), `CSRF_TOKEN_MISMATCH` (403). The existing `UNAUTHENTICATED`, `FORBIDDEN` and `RATE_LIMITED` are reused.

## 9. Email

- **Mailers:** `AuthMailer`, using text and HTML templates (`templates/email/...`), with: staff invitation, password reset, email verification and "your password was changed".
- **Links:** built from the store's **primary host**, with the scheme set by `APP_URL_SCHEME` (https in production).
- **Transport:** set by environment (`MAIL_TRANSPORT=smtp|file`, plus `SMTP_*` settings).
  - Development defaults to a `FileTransport`, which writes `.eml` files to `tmp/mail/` so you can open invitation and reset links locally.
  - Tests use Cake's test transport and assertions.
- **Sending:** synchronous for now; a queue comes with Phase 23 (notifications). A failed send is logged, and the response is still 202 where applicable.

## 10. Frontend (admin SPA)

- **Screens:**
  - **Login**
  - **Forgot password**
  - **Reset password** (reads `#token`)
  - **Accept invitation** (sets name and password)
  - **Change password**
  - **Staff:**
    - list with role and status badges and a filter
    - invite modal
    - change role
    - disable / enable
    - resend invitation
- **Auth guard:**
  - every `/admin/*` route except the auth screens loads `/auth/me`
  - a 401 sends the user to `/admin/login?next=…`
  - the top bar shows the user menu and logout
- **Navigation:** shows only items the user has permission for (cosmetic only; the backend decides).
- **API client:**
  - sends `X-CSRF-Token` from the `csrfToken` cookie on unsafe methods
  - on 401, sends the user to login
  - on 403, shows a "not allowed" state
  - form validation errors map to fields
- **States and accessibility:** loading, error and empty states; accessible forms with labels, error summary and focus management.
- Customer screens are not in this phase (P3-D4).

## 11. Onboarding changes

- **Owner in the setup call:** `TenantDBCloneService::setupViaEcommerce()` sends `owner: {name, email}` of the store's user in the signed setup body. The success text adds "check your email to set your store password".
- **New "Store admins" tab** on the Onboarding admin store page:
  - Visible and usable **only by the Onboarding `super-admin` role**, checked in the Onboarding controller too, not just hidden.
  - Lists the store's admins and lets the super admin invite one, change role, disable/enable and resend an invitation, all through the §8a signed APIs (`EcommerceRegistryClient` gains these calls).
  - Errors from the ecommerce app (e.g. "last Super Admin") are shown as messages.
- **Password sync:** `syncUserCredentials()` stays a no-op. Store admins manage their passwords in the store.

## 12. Tests (acceptance mapping)

| Criterion | Tests |
|---|---|
| Unauthenticated users can't reach protected APIs | Route-table test: every `/api/v1/admin/*` and `/api/v1/customer/*` route except the public auth ones returns 401 without a session. Covers each controller. |
| Users can't act outside their permissions | Per endpoint: an allowed role succeeds and a denied role gets 403. Policy rules: last owner, self-demotion, owner-only grant, disabled user. A customer session calling admin APIs gets 401. |
| Tenant A users can't authenticate into or access tenant B | Real `tnt_testalpha`/`tnt_testbeta`. Alpha's credentials on the beta host get 401. Alpha's session cookie and CSRF cookie replayed on beta get 401. An alpha reset token used on beta is rejected. The same email can be different users in each store. |
| Reset tokens time-limited and single-use | Expired, used, wrong-purpose and other-tenant tokens are rejected. A second use is rejected. Requesting a new token invalidates old ones. Only the hash is stored. |
| Login and reset abuse protections | Lockout after 5 failures (also with the right password), per-IP limit, 429 + `Retry-After`, the same message for unknown and wrong users, timing guard via dummy hash, rate limits on forgot/register. |
| Positive and negative authorization | As above, plus CSRF: an unsafe call without or with a wrong token gets 403. Session rotation on login, idle/absolute expiry, revoke-all on password change. |
| Admin vs customer separation (P3-D6) | An admin cookie on customer routes is ignored (401), and the reverse. A staff reset token is rejected by the customer reset endpoint, and the reverse. Lockouts don't cross over. The same email works as two independent accounts. Admin routes never write a customer session row, and the reverse. |
| Only super admins manage store admins (P3-D5) | Every non-Super-Admin role gets 403 on all staff, roles and audit endpoints. The catalog refuses to grant reserved permissions to other roles. Platform APIs: valid signature + actor → works and is audited as the platform actor; missing actor or bad signature → 401; on a store host → 404; the last-Super-Admin rule still applies. Onboarding: the tab and its actions are refused for Onboarding `admin`/`client` roles. |
| Other | Argon2id hashes; no secrets in logs, responses or audit metadata; setup API creates the Owner once (idempotent); migrations up/down; frontend screens (login error/lockout, guard redirect, staff invite flow, 403 state). |

CI already provisions real tenant databases (Phase 02), so the isolation tests run there too.

## 13. Documentation

- **New:**
  - `docs/AUTH_ARCHITECTURE.md`: strategy, session lifecycle, CSRF, permission catalog, roles table, rate limits, token rules, email, how to add a permission in later phases
- **Updated:**
  - `SECURITY.md`
  - `API_STANDARDS.md`: endpoints and codes
  - `DATABASE_DESIGN.md` / `DATABASE_RELATIONSHIPS.md`: tenant tables and ER diagram
  - `REGISTRY_CONTRACT.md` §11: owner block
  - `TESTING_STRATEGY.md`, `DEPLOYMENT.md` (mail and session env), `DEPENDENCIES.md`
  - Onboarding `docs/20-build-progress.md`
- **Phase files:** record, logs and tracker.

## 14. New dependencies (approval)

| Package | Why |
|---|---|
| `cakephp/authentication` ^3 | Official CakePHP identity and session authenticators, password identifier and middleware. Avoids hand-rolled login code. |
| `cakephp/authorization` ^3 | Official policy layer: request and resource policies, plus a check that every action was authorized. |

No frontend dependency: forms use React plus the existing client.

## 15. Defaults I'll use unless you object

| Setting | Default |
|---|---|
| Staff session timeout | 30 min idle / 12 h absolute |
| Customer session timeout | 24 h idle / 30 days absolute |
| Login lockout | 5 failures → 15 min (doubling, max 24 h); IP 20 / 15 min |
| Token lifetimes | invitation 72 h, reset 60 min, verification 48 h |
| Password policy | 12–200 characters; can't contain the email's local part; no other complexity rules (NIST-style) |
| Roles per staff user | one |
| Dev email | `.eml` files in `tmp/mail/` |
| Platform host | no login at all |
| Custom domain and subdomain of one store | separate cookies, so log in on each (documented) |

## 16. Risks and assumptions

| # | Risk / assumption | Mitigation |
|---|---|---|
| A1 | Rate limits and the file cache are per server | Redis before running more than one web server (same note as the registry cache) |
| A2 | `staff_sessions` / `customer_sessions` tables grow | Session garbage collection + `bin/cake tenant sessions-gc --all` (cron) |
| A3 | Shared IPs (offices, NAT) hit IP limits | Per-account limits are the main guard; IP limits are generous |
| A4 | Email not configured in dev or production | File transport in dev; production must set SMTP (documented); the owner invitation can be re-sent from the CLI |
| A5 | Enabling CSRF on `/api/v1` changes Phase 01–02 behaviour | All Phase 01–02 API calls are GET, so nothing breaks; tests updated |
| A6 | `GET /api/v1/tenant` stayed public in Phase 02 | It stays public: name, status and host only, which the storefront will need |
| A7 | No MFA in this phase | Not in the brief; listed for Phase 25 (hardening) |
| A8 | Existing stores alpha, beta, gamma and delta have no Owner | CLI `bin/cake user invite-owner --tenant <uuid> --email … --name …`; delta's owner can also come from an Onboarding resync of the setup call |

## 17. Implementation order (after approval)

1. dependencies, config (mail, session, rate-limit cache), error codes
2. tenant migrations + table classes + role catalog sync
3. password hashing, token service, rate limiter, audit service
4. tenant DB session handler + authentication services (staff/customer) + CSRF on `/api/v1`
5. staff auth APIs (login, logout, me, forgot, reset, invitation, change)
6. authorization: permission check, policies, staff/roles/audit APIs
7. customer auth APIs
8. mail templates + file transport + setup API owner invitation + CLI `user invite-owner`
9. platform super admin APIs (§8a)
10. Onboarding: owner in setup call; "Store admins" tab for the super-admin role
11. SPA: client CSRF/401, guard, auth screens, staff screens (shown to Super Admin only)
12. tests (unit, API, authorization matrix, tenant isolation, admin/customer separation, platform APIs, abuse), CI
13. docs, record, tracker

Each step is logged in `PHASE_03_IMPLEMENTATION_LOG.md`.

## 18. Not in Phase 03

- admin dashboard shell, navigation design and store settings (Phase 04)
- ~~custom role editor~~ → moved into Phase 03 by Addendum A (§19, P3-D8)
- customer storefront pages
- customer profiles, addresses and companies (Phase 10)
- dealer companies and users (Phase 10)
- MFA and SSO
- API tokens for POS/mobile (Phases 21/24)
- notification queue (Phase 23)

## 19. Addendum A — Role management (P3-D8…P3-D11)

**Status:** **approved** by the user 2026-12-03 and **implemented** the same day. Requested after implementation; built inside Phase 03 (P3-D8).

### A1. What changes
- **Permissions stay in code** (`App\Auth\Permission`), now with a label, group and description for each, so the UI can show them. **Roles become data** that the Super Admin manages per store.
- **System roles** (the 13 from the catalog) keep their codes and defaults.
  - The Super Admin can change their permissions (P3-D9) and reset them to defaults.
  - They can't be deleted.
  - **Super Admin (Owner) itself is locked**: always all permissions, not editable.
- **Custom roles**: create, rename, describe, set permissions, delete.
  - Delete is refused (409) while any store admin has the role.
  - The code is generated (`custom_<slug>`), and the name is unique per store.
- **Reserved permissions stay Super Admin only** (P3-D10): `staff.view`, `staff.manage`, `roles.view`, `audit.view` and the new `roles.manage`. The editor shows them as "Super Admin only"; the API refuses them for any other role (422).
- **Effect is immediate**: permissions are read from the database on every request, so a change applies to signed-in admins on their next request. No sign-out is needed.

### A2. Schema (tenant migration `AddRoleCustomization`)
- `roles.is_customized` (BOOL, default false): a system role whose permissions the Super Admin changed.
- `RoleCatalog::sync()` (runs after every tenant migration) then:
  - updates names and descriptions of system roles
  - resets permissions only for **non-customized** system roles
  - keeps customized and custom roles' permissions, removing only codes that no longer exist and any reserved code
  - always gives Super Admin every permission

  Consequence: when a later phase adds a module permission, customized and custom roles don't get it automatically. The Super Admin grants it in the editor, or uses "Reset to defaults" on a system role.

### A3. APIs (store, `/api/v1/admin`)
| Method | Path | Permission |
|---|---|---|
| GET | `/roles` (now with `is_system`, `is_customized`, `staff_count`) | `roles.view` |
| GET | `/permissions` (catalog: code, label, group, description, `reserved`) | `roles.view` |
| POST | `/roles` `{name, description?, permissions[]}` → 201 | `roles.manage` (new, reserved) |
| PATCH | `/roles/{code}` `{name?, description?, permissions?}` | `roles.manage` |
| DELETE | `/roles/{code}` (custom, unused) | `roles.manage` |
| POST | `/roles/{code}/reset` (system roles) | `roles.manage` |

- Errors: 422 for unknown or reserved permissions, an empty or duplicate name, or editing Super Admin; 409 for deleting a role in use or deleting a system role; 404 for an unknown role.
- Audit: `role.created`, `role.updated` (permission diff: added and removed), `role.deleted`, `role.reset`.

### A4. Platform super admin (P3-D11, interim like P3-D7)
- Signed internal APIs mirror A3 with `X-Platform-Actor`:
  - `GET /api/internal/v1/tenants/{uuid}/permissions`
  - `POST /api/internal/v1/tenants/{uuid}/roles`
  - `PATCH|DELETE /api/internal/v1/tenants/{uuid}/roles/{code}`
  - `POST /api/internal/v1/tenants/{uuid}/roles/{code}/reset`
  - The existing `GET …/roles` gains the new fields.
  - Audited as `platform:<id>`, with the same rules.
- Onboarding: the Store admins area gets a **Store roles** tab (super-admin only): list, create, edit permissions (grouped checkboxes, reserved shown locked), delete, reset.

### A5. Admin SPA
- New **Roles** screen, shown with `roles.view` (Super Admin):
  - list with type (System / Custom / Customized) and the number of admins
  - create/edit form with permissions grouped and labelled, reserved ones locked as "Super Admin only"
  - delete with confirmation; reset to defaults
- Store admins: the role picker lists custom roles too (it already reads `/roles`).

### A6. Tests
- **CRUD**: duplicate and empty names; unknown and reserved permissions refused; Super Admin immutable; system role can't be deleted; role in use can't be deleted.
- **Reset and sync**: reset restores defaults; `sync()` keeps customizations and still syncs non-customized roles.
- **Live effect**: a permission change takes effect on the next request of a signed-in admin.
- **Access**: every non-Super-Admin role gets 403 on the new endpoints; `AuthRoutesTest` covers the new routes.
- **Platform**: platform APIs, with the signed actor and audit.
- **Onboarding**: client tests.
- **Frontend**: Roles screen tests.
- **Migration**: up/down.

### A7. Note
Today non-Super-Admin roles have only `account.self` to give. The module permissions (`catalog.*`, `orders.*`, …) arrive with their phases, starting with Phase 04. So the editor is ready now, but there is little to grant until then. Each later phase adds its permissions to the catalog, which makes them appear in the editor automatically.

### A8. Order
1. Permission catalog metadata and `roles.manage`.
2. Migration and the `sync()` change.
3. `RoleService` and the store APIs.
4. Platform APIs.
5. SPA Roles screen.
6. Onboarding Store roles tab.
7. Tests and docs (AUTH_ARCHITECTURE, API_STANDARDS, REGISTRY_CONTRACT §12, DATABASE_DESIGN), log, record.

## 20. Addendum B — Only Super Admin is built in (P3-D12, P3-D13)

**Status:** decided by the user 2026-12-03 ("implement now") and **implemented** the same day. Supersedes the built-in roles of §4 and the customize/reset part of Addendum A.

- `RoleCatalog` defines **only Super Admin (Owner)**: always every permission, locked.
- Every other role is a store-defined role: the Super Admin (or the platform super admin, P3-D11) creates it, chooses its permissions (never the reserved ones, P3-D10), renames it, deletes it when unused, and assigns it to store admins.
- No "built-in", "customized" or "reset to defaults" any more: tenant migration `DropRoleCustomization` removes `roles.is_customized`; the reset endpoints (store and platform) and Onboarding's reset button are removed.
- Existing stores (P3-D13): `RoleCatalog::sync()` removes former built-in roles that no admin has and turns assigned ones into ordinary roles (same name and permissions). Idempotent; runs with `bin/cake tenant migrate --all`.
- A new store starts with Super Admin only. The owner creates roles first, then invites admins into them (or makes them Super Admin).
- Later phases: new module permissions appear in the role editor; only Super Admin gets them automatically.
