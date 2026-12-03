# Phase 03 — Implementation Log

Running record of Phase 03 implementation, written as the work happens. Plan: [PHASE_03_PLAN.md](PHASE_03_PLAN.md). Decisions: [PHASE_03_PLANNING_LOG.md](PHASE_03_PLANNING_LOG.md).

## Dependencies added (purpose documented, as the user asked)

| Package | Version | Purpose | Where used |
|---|---|---|---|
| `cakephp/authentication` | ^3.0 (3.3.7) | Official CakePHP authentication middleware, identity object and authenticator/persistence interfaces. The app plugs in its own tenant-DB session authenticator. | `src/Auth/AuthServiceProvider.php`, `src/Auth/Authenticator/TenantSessionAuthenticator.php`, `config/routes.php` |
| `cakephp/authorization` | ^3.0 (3.5.3) | Official policy layer: request-level policy check on every admin route, plus a check that every request was actually authorized (`requireAuthorizationCheck`). | `src/Policy/RequestPolicy.php`, `config/routes.php` |

## Deviations from the plan

| # | Plan said | Done instead | Why |
|---|---|---|---|
| D1 | `TenantDatabaseSession` PHP session handler + `SessionSelectionMiddleware` | Own `SessionStore` (tenant DB) + `TenantSessionAuthenticator` for cakephp/authentication; the realm is chosen by **route-scoped** middleware (`/api/v1/admin` = staff only, `/api/v1/customer` = customer only) | PHP's native session is one global session per process/request and cannot cleanly host two independent cookies; the own store keeps staff and customer sessions fully apart (P3-D6), stores only hashed ids and is testable without PHP session globals. Same behaviour: server-side sessions in the tenant DB, rotation on login, idle + absolute timeouts, revoke-all. |
| D2 | Session tables `id VARCHAR(128)`, `data BLOB`, user id NULL | `id CHAR(64)` = SHA-256 of the cookie value; no `data`; `tenant_uuid`, `absolute_expires` columns; user FK NOT NULL | A database read does not give usable session ids; rows exist only for signed-in users; tenant binding and absolute expiry are explicit columns. |
| D3 | Customer register → 201 | Always **202** with the same message, also for an already registered email (no mail sent then) | Prevents discovering customer emails through registration. |
| D4 | Resource policies (e.g. `StaffUserPolicy`) | Request-level `RequestPolicy` (route `_permission`) + all store-admin rules in `StaffAccountService` | The same rules must apply to the store's own admin API **and** the platform super admin API (§8a); one implementation instead of two. |
| D5 | `X-Platform-Actor` "covered by the signature" | The canonical string gets an optional 6th line with the header value (only when sent) | Backward compatible with the Phase 02 push/setup signature; the actor cannot be added, removed or changed without the key. Documented in REGISTRY_CONTRACT. |
| D6 | — | `TenantScope::runForProvisioning()` | The owner is invited during setup while the store is still `provisioning`; normal `run()` refuses non-active stores. Only terminated stores are refused. |
| D7 | — | `TenantAwareTable::defaultConnectionName()` opens the tenant connection | Bug found when the first real tenant Table was used: the `tenant` connection is registered lazily, but the Table locator looks it up by name first. |
| D8 | Lockout → same 401 message | Same 401 `INVALID_CREDENTIALS`, message "Invalid email or password, or the account is temporarily locked." | One message for every failure (no enumeration) that still tells a locked-out user why. |
| D9 | "Last active Super Admin can't be removed" | Counts non-disabled Super Admins (active **or invited**) | A store whose only owner has not accepted the invitation yet must not be left without one either. |
| D10 | SPA reads the CSRF cookie | CSRF cookie stays HttpOnly; the token is given to the SPA in a `<meta name="csrf-token">` tag of the admin page | Keeps the cookie unreadable to scripts; the header value is Cake's salted token (works with the cookie). |
| D11 | — | Staff cookie = browser-session cookie; customer cookie persists until the absolute expiry (30 days) | Store admins on shared computers are signed out when the browser closes; customers stay signed in as expected. Server-side timeouts apply to both. |

## Steps

### Step 0 — Approval (2026-12-03)
- User: "yes, i approve this plan" (plan rev. 2 incl. §14 dependencies and §15 defaults). P3-D7: §8a is an interim design, kept self-contained.

### Step 1 — Dependencies, config, error codes (2026-12-03)
- `composer require cakephp/authentication:^3.0 cakephp/authorization:^3.0` (3.3.7 / 3.5.3), no advisories.
- `config/app.php`: `Auth` block (approved defaults: cookies, timeouts, lockout, limits, token TTLs, password length, `urlScheme`), `rate_limit` cache (file, per server), mail: `MAIL_TRANSPORT=file|smtp`, `MAIL_FROM_*`, `SMTP_*`; `skipLog` + authentication/authorization exceptions (audited instead).
- `config/.env.example`: Phase 03 section. Local `config/.env`: appended the non-secret dev values (`APP_URL_SCHEME=http`, `MAIL_TRANSPORT=file`, `MAIL_FROM_*`).
- `ErrorCode`: `INVALID_CREDENTIALS`, `EMAIL_NOT_VERIFIED`, `INVALID_TOKEN`, `CSRF_TOKEN_MISMATCH`. `ApiErrorMapper`: CSRF failures → `CSRF_TOKEN_MISMATCH`; plugin 401/403 keep the generic message (plugin messages name policies and request targets). `ApiException` can carry headers (`rateLimited()` → 429 + `Retry-After`).
- `src/Mailer/Transport/FileTransport.php`: dev transport writing `.eml` files to `tmp/mail/`.

### Step 2 — Tenant migrations, tables, role catalog (2026-12-03)
- `config/Migrations/Tenant/`: `CreateRoles` (roles, role_permissions), `CreateStaffAuth` (staff_users, staff_auth_tokens, staff_sessions), `CreateCustomerAuth` (customers, customer_auth_tokens, customer_sessions), `CreateAuditEvents`. First real tenant tables.
- `src/Auth/Permission.php` (codes, reserved set, route markers), `src/Auth/RoleCatalog.php` (13 system roles; reserved permissions only for `super_admin`, validated on every call; idempotent `sync()`).
- `TenantMigrator` runs `RoleCatalog::sync()` after every migration run (migration account has DML).
- Table classes for all nine tables (extend `TenantAwareTable`).
- `bin/cake tenant migrate --all`: alpha, beta, gamma, delta migrated; alpha checked: 10 tables, 13 roles, Super Admin has the 5 permissions, other roles `account.self` only.

### Step 3 — Core auth services (2026-12-03)
- `Realm` enum (staff/customer: tables, cookie, timeouts, token purposes), `TokenPurpose`, `PasswordHasher` (argon2id, dummy verify for unknown accounts, rehash), `PasswordPolicy` (12–200, not containing the email name), `EmailAddress`.
- `TokenService` (32 bytes base64url, SHA-256 stored, new token invalidates older ones, `consume()` checks realm/purpose/expiry/use and runs the caller's work in the same transaction with `SELECT … FOR UPDATE`).
- `RateLimiter` (fixed windows in `rate_limit` cache, hashed keys incl. tenant uuid, realm-prefixed buckets).
- `AuditLogger` (drops secret-looking metadata keys; failures logged, never fatal), `Actor` (staff/customer/platform/system + anonymous).
- `AuthNotifier` + `AuthMailer` + templates (`templates/email/{html,text}/auth_*`, layout `auth`): links from the store's primary host + `Auth.urlScheme`, token in the URL fragment; mail failures logged, never fatal.

### Step 4 — Sessions, authentication, CSRF (2026-12-03)
- `Auth/Session/SessionStore` (D1/D2/D11), `Auth/Authenticator/TenantSessionAuthenticator`, `Auth/IdentityLoader` (only active accounts; staff identity has role + permissions), `Auth/AuthServiceProvider` (fresh plugin services per request, per realm).
- `config/routes.php`: CSRF on `/api/v1`; `/api/v1/admin` scope: tenant host only → staff authentication → require identity → authorization → request policy; `/api/v1/customer` scope: tenant host only → customer authentication → require identity. Every route has `_permission`.
- `Middleware/TenantHostOnlyMiddleware` (404 on the platform host), `Middleware/RequireIdentityMiddleware` (401 unless `_permission` is public), `Policy/RequestPolicy` (deny by default).

### Step 5–7 — Staff, authorization and customer APIs (2026-12-03)
- `Service/Auth/LoginService` (IP limit, per-account lockout with doubling, dummy hash, generic 401, `EMAIL_NOT_VERIFIED` only after the right password, rehash, audit).
- `Service/Auth/PasswordService` (forgot → always 202; reset → single use, revokes all sessions, "password changed" email; change → keeps the current session only).
- `Service/Auth/StaffAccountService` (list, roles, invite, inviteOwner, update with all P3-D5 rules, resend, accept invitation).
- `Service/Auth/CustomerAccountService` (register → 202 always, verify email, resend verification).
- Controllers: `Api/V1/Admin/{Auth,Staff,Roles,AuditEvents}Controller`, `Api/V1/Customer/AuthController`, base `Api/V1/AuthenticatedApiController` (identity, actor, IP, pagination `meta.pagination`).

### Step 8–9 — Owner invitation, CLI, platform super admin API (2026-12-03)
- Setup API accepts `{"owner": {"name", "email"}}` → `owner: invited | exists | invalid | failed | not_requested` in the response; never fails the setup.
- `bin/cake user invite-owner --tenant --email --name`; `bin/cake tenant sessions-gc --all|--tenant`.
- `Api/Internal/V1/StaffController`: list / invite / update / resend / roles for any store, `X-Platform-Actor` required and signed (D5), runs in `TenantScope`, audited as actor type `platform`.

### Manual check through Apache (2026-12-03)
- `bin/cake user invite-owner` for alpha → `.eml` in `tmp/mail/` with `https://alpha.shopify.local/admin/accept-invitation#token=…` (scheme then switched to http for local dev via `APP_URL_SCHEME`).
- On `alpha.shopify.local`: POST without CSRF header → 403 `CSRF_TOKEN_MISMATCH`; weak password on accept → 422; accept → owner active; same token again → 400 `INVALID_TOKEN`; wrong password → 401 `INVALID_CREDENTIALS`; login → `STAFFSESSID` cookie, `me` returns role + 5 permissions; `GET /staff` → paginated list; staff cookie on `/api/v1/customer/auth/me` → 401; alpha staff cookie on beta → 401; `/api/v1/admin/auth/me` on the platform host → 404.
- Note: the CSRF cookie value is URL-encoded in the cookie header; API clients must send the decoded value (the SPA gets it from the page, D10).

### Tests (2026-12-03)
- Existing tests updated for the approved behaviour change (plan risk A5): `HealthControllerTest` (a token-less POST to `/api/v1` now fails CSRF with 403 `CSRF_TOKEN_MISMATCH`), setup test (response gains `owner`; the test now empties the tenant schema with `TestTenants::emptySchema()` instead of dropping only the migrations table, which would break now that tenant tables exist).
- `tests/bootstrap.php`: `rate_limit` cache in memory, mail transport `Debug` (tests that read mail use Cake's `EmailTrait`), http links.
- `tests/TestSuite/AuthTestCase.php`: base for HTTP tests against the real `tnt_testalpha`/`tnt_testbeta` (registered + migrated, auth tables emptied per test, explicit cookies, double-submit CSRF header like the SPA, frozen clock moved with `travel()`). `TestTenants` gained `migrate()`, `emptySchema()`, `truncateAuthTables()`, `pdo()`.
- New: `Auth/RoleCatalogTest`, `Auth/PasswordTest`, `Routing/AuthRoutesTest` (every admin/customer route declares `_permission`; reserved permissions on management routes; only sign-in flows public), `Controller/Api/V1/Admin/StaffAuthApiTest` (17), `…/StaffManagementApiTest` (7, full role matrix), `…/Customer/CustomerAuthApiTest` (8), `Auth/AuthSeparationAndIsolationTest` (8), `Controller/Api/Internal/V1/StaffControllerTest` (7, platform APIs + owner in setup), `Migrations/TenantAuthSchemaTest` (migrate → rollback → migrate).
- Pitfall: Cake's `enableCsrfToken()` only puts the token in form data, not in a header, so JSON-body tests set the cookie + `X-CSRF-Token` header themselves.
- Result: **239 tests, 1382 assertions OK** with `REQUIRE_TENANT_DB_TESTS=1`; PHPStan level 8 clean; PHPCS clean (44 over-long lines wrapped; `RoleCatalog::role()` helper; `TokenService::invalidToken()` shared by the services).

### Step 11 — Admin SPA (2026-12-03)
- Backend: the `/admin` page renders `<meta name="csrf-token">` (D10) and sends `Cache-Control: no-store`.
- `shared/api/client.ts`: `X-CSRF-Token` on unsafe methods, `apiPost`/`apiPatch`, `fieldErrors()`, `admin:unauthenticated` event on 401 `UNAUTHENTICATED` (not on a failed login).
- `shared/ui/Form.tsx` (labelled fields, `aria-invalid`/`aria-describedby`, focused error summary), `ForbiddenState`, `shared/url/token.ts` (reads `#token=` once and removes it from the address bar/history).
- `modules/auth`: `AuthProvider` + `RequireAuth` (redirect to `/login?next=`) + `RequirePermission`, `useAuth` (`safeNext` prevents open redirects), `LoginPage`, forgot / reset / accept-invitation / change-password screens.
- `modules/staff`: store-admin list (search, status and role filters, pagination), invite dialog (`role="dialog"`, focus on open, Escape closes, focus returns), change role, disable/enable, resend invitation; own row read-only; server rule errors shown as messages. Navigation shows "Store admins" only with `staff.view`.
- Tests: `AuthScreens.test.tsx` (redirect to login and back, CSRF header from the page, error and rate-limit messages, "not allowed" for other roles, sign out, token from fragment, field errors), `StaffPage.test.tsx` (list, invite, server rule message, dialog focus/Escape, 403), client tests. **25 vitest tests pass**; `tsc -b` and `oxlint --deny-warnings` clean; production build OK.
- Through Apache: `/admin/login` page carries the meta token; login with it works; `/audit-events` lists the login events.

### Step 10 — Onboarding app (2026-12-03)
- `EcommerceRegistryClient`: `setup($uuid, $owner)`, `staffList/staffRoles/staffInvite/staffUpdate/staffResendInvitation` with signed `X-Platform-Actor` (6th canonical line, same vector as the ecommerce verifier), GET signed with an empty body, PATCH support.
- `TenantDBCloneService::setupViaEcommerce()` sends the store owner (user name + email, else the store's) and logs a warning when the owner was not invited.
- "Store admins" tab on the admin store edit page: `StoreAdminsService` + `Admin\StoreAdminsController` (super-admin checked in the controller) + `templates/element/AdminStore/tab_store_admins.php` + 3 routes. Self-contained for P3-D7.
- Tests: 6 new (39 service tests pass; the 5 pre-existing `PagesControllerTest` failures unchanged). PHPStan: no new findings beyond the `$this->Authentication` access every admin controller there has.
- Through Apache: as `super@gmalai.com` the delta tab listed no admins and 13 roles; inviting `client@test.local` as Super Admin → invited owner in `tnt_delta`, audit `platform / 19 / staff.invited`, email in `tmp/mail/`. As `admin@test.local`: no tab, direct POST → 403, nothing created.
- `docs/20-build-progress.md` entry added there.

### Step 13 — Docs, CI (2026-12-03)
- New `docs/AUTH_ARCHITECTURE.md`. Updated SECURITY (§3, §10), API_STANDARDS (codes, pagination, §9–10 endpoints), DATABASE_DESIGN (§6 tenant tables), DATABASE_RELATIONSHIPS (tenant ER diagram), REGISTRY_CONTRACT (§5 actor line, §11 owner, new §12 platform staff API), TESTING_STRATEGY (§5 writing auth tests), DEPLOYMENT (env, cron, Redis note, migrate + invite-owner after pulling), DEPENDENCIES, ARCHITECTURE, TENANT_ARCHITECTURE, README.
- CI: smoke test now also runs `user invite-owner` (file mail transport) and `tenant sessions-gc --all`. **Fixed a Phase 02 slip**: the provisioner step had a literal `\n` instead of a line continuation (a shell-escaping accident when the file was written), which would have broken that CI step; it has not run yet because nothing was pushed.
- Final checks: PHPUnit **239 tests / 1382 assertions OK** (`REQUIRE_TENANT_DB_TESTS=1`), PHPStan L8 no errors, PHPCS clean, secrets check clean, vitest 25 passed, `tsc -b` + oxlint clean, build OK.
- Record: [PHASE_03_RECORD.md](PHASE_03_RECORD.md). Tracker → **Awaiting review**.

## Addendum A — Role management (P3-D8…P3-D11)

### Step A0 — Approval (2026-12-03)
- User requested role management by the Super Admin after the Phase 03 implementation; decisions P3-D8…P3-D11; addendum plan (PHASE_03_PLAN.md §19) approved: "yes approved".

### Step A1–A4 — Backend (2026-12-03)
- `Permission`: `catalog()` with label / group / description per code (UI metadata); new reserved `roles.manage`; `all()` derived from the catalog.
- Tenant migration `20261203210000_AddRoleCustomization`: `roles.is_customized`, unique role name. `RoleCatalog::sync()`: Super Admin always all permissions; non-customized system roles reset to defaults; customized and custom roles keep their permissions (only unknown / reserved codes removed). Applied to alpha, beta, gamma, delta (`tenant migrate --all`); Super Admin now has 6 permissions.
- `Service/Auth/RoleService`: list (type, locked, staff count), permission catalog, create (code `custom_<slug>[_N]`), update (custom: name/description/permissions; system: permissions only → `is_customized`), delete (custom and unused only), reset (system only); Super Admin locked; reserved permissions refused (422); every change audited (`role.created|updated|deleted|reset` with permissions added/removed). `Actor::canManageRoles()`. `StaffAccountService::roles()` removed (RoleService::list replaces it).
- Store API `/api/v1/admin`: `GET|POST /roles`, `PATCH|DELETE /roles/{code}`, `POST /roles/{code}/reset`, `GET /permissions` (`roles.view` / `roles.manage`).
- Platform API (P3-D11): `Api/Internal/V1/RolesController` (`GET|POST /tenants/{uuid}/roles`, `PATCH|DELETE …/roles/{code}`, `POST …/reset`, `GET …/permissions`); shared `PlatformActorTrait` (internal StaffController uses it too; its old `roles` action moved here, same URL).
- Slip caught and undone: running `phpcbf` on the whole `config/` folder rewrote `bootstrap.php`, `plugins.php` and the FQCNs in `app.php`; restored from git / reverted, so only the intended Phase 03 lines differ. (Run phpcbf only on `src tests config/Migrations`.)
- Tests: `RoleManagementApiTest` (8: catalog, CRUD, validation, reserved refused on create and edit, Super Admin locked, customize → survives sync → reset, admins stay signed in on role change, other roles 403), platform role test, route-permission and schema tests updated. **248 tests, 1498 assertions OK.**

### Step A5 — Admin SPA Roles screen (2026-12-03)
- `modules/roles/{api.ts, RolesPage.tsx, RoleDialog.tsx, RolesPage.test.tsx}`; `apiDelete()` in the client; "Roles" in the navigation with `roles.view`; route `/roles` behind `RequirePermission`.
- List with type badge (Owner / Built-in / Built-in, changed / Custom), permissions by label, number of admins; Owner row has no actions. Create/edit dialog: permission checkboxes grouped and labelled, reserved ones disabled with "Super Admin only", built-in roles edit permissions only; reset for changed built-in roles; delete (with confirmation) for custom roles; server refusals shown as messages.
- vitest **28 passed** (3 new); `tsc -b`, oxlint clean; production build OK.

### Step A6 — Onboarding "Store roles" tab (2026-12-03)
- Client `rolePermissions/roleCreate/roleUpdate/roleDelete/roleReset` (signed actor; DELETE signed with an empty body), `StoreAdminsService` role methods + permission catalog in `load()`, `StoreAdminsController::role*` (super-admin check), 4 routes, `tab_store_roles.php`, tab on the store edit page.
- 1 new client test (40 service tests pass; 5 pre-existing `PagesControllerTest` failures unchanged). Through Apache on delta as `super@gmalai.com`: created / renamed / deleted a custom role (audit `platform / 19 / role.*`), a reserved permission refused with the store's message; as `admin@test.local`: no tab, POST → 403.

### Step A7 — Docs and final checks (2026-12-03)
- AUTH_ARCHITECTURE §8 (roles are data; rules; sync behaviour; how later phases add permissions), API_STANDARDS §10 (role endpoints), REGISTRY_CONTRACT §12 (platform role API + rules), DATABASE_DESIGN (`is_customized`, unique name), SECURITY; "custom role editor" removed from the not-in-scope lists; Onboarding `docs/20-build-progress.md`.
- PHPUnit **248 tests / 1498 assertions OK** (`REQUIRE_TENANT_DB_TESTS=1`), PHPStan L8 no errors, PHPCS clean, secrets check clean; vitest 28 passed.

## Addendum B — Only Super Admin is built in (P3-D12, P3-D13)

### Step B1 — Backend (2026-12-03)
- `RoleCatalog`: defines only Super Admin (all permissions). `sync()`: upserts Super Admin; **P3-D13**: former built-in roles with no admin are deleted, assigned ones become ordinary roles (`is_system = 0`, same name and permissions); unknown / reserved codes removed from every other role. Idempotent.
- Tenant migration `20261203220000_DropRoleCustomization` (removes `roles.is_customized`; reversible). `RoleService`: no built-in / customized / reset logic; every role except Super Admin can be renamed, re-permissioned and (when unused) deleted. Reset endpoints removed from the store and platform APIs.
- `bin/cake tenant migrate --all`: alpha, beta, gamma and delta now hold only `super_admin` (no admin had another role, so all 12 former roles were removed).
- Tests: `AuthTestCase::ensureRole()` creates store roles on demand (`createStaff()` uses it); `TestTenants::truncateAuthTables()` also removes store roles between tests. `RoleManagementApiTest` rewritten (new store = Super Admin only, create → assign by invite and by role change → rename → delete, permission change audited, validation, reserved refused, Super Admin locked, P3-D13 migration behaviour, other roles 403). Role catalog, staff management, schema and route tests updated. **250 tests / 1287 assertions OK**; PHPStan, PHPCS clean.

### Step B2 — SPA and Onboarding (2026-12-03)
- SPA: Roles screen without types/reset (Owner badge on Super Admin; hint when only Super Admin exists); role dialog always edits name, description and permissions; invite dialog no longer preselects a role ("Choose a role…", hint to create roles first). vitest 28 passed, `tsc`, oxlint clean, build OK.
- Onboarding: `roleReset` removed (client, service, controller, route); Store roles tab without types/reset, edit form with name, description and permissions for every role but Super Admin. 40 service tests pass. Through Apache on delta: tab lists only Super Admin; created "Order desk" → offered in the Store admins invite picker; deleted it (audit `role.created`, `role.deleted`).

### Fix after commit 2a65083 — CI secrets check (2026-12-03)
- GitHub CI failed in `scripts/ci/check-no-secrets.sh` on four false positives (a frontend test password, the UI text "Choose a new password", and the constants `STAFF_RESET_PASSWORD` / `CUSTOMER_RESET_PASSWORD` holding page paths). Locally the script had passed because it scans only **tracked** files and the new files were not committed yet. Lesson: run it after `git add`.
- Fixes: the constants are now `STAFF_RESET_PAGE` / `CUSTOMER_RESET_PAGE`; the title text moved into a `TITLES` map; the script also skips frontend test files (`*.test.ts(x)`, `frontend/src/test/`), like it already skips PHP `tests/`. Verified that a planted `password => '…'` in `src/` and in `frontend/src/` is still caught. PHPStan, auth API tests, frontend typecheck/lint/tests pass.

### CI (2026-12-03)
- User pushed `main` (up to `3fa5ae6`); GitHub CI passed (user: "done it worked").

## Phase approved (2026-12-03)
- User: "I approve Phase 03". Phase 03 marked **Complete** in the tracker and record.
