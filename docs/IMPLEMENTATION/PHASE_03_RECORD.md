# Phase 03 — Completion Record

**Phase:** Authentication & authorization
**Status:** Complete — approved by the user 2026-12-03 ("I approve Phase 03"). CI green on `3fa5ae6`.

## 1. Summary

### Store admins
- Store admins sign in to each store's `/admin` with email and password.
- Sessions are kept on the server, in **that store's own database**, and every unsafe API call is CSRF-protected.
- Only the store's **Super Admin (Owner)** can see or manage store admins, roles and the audit log. Every other role is refused by the server, not only hidden in the UI.

### Customers
- Customers have their **own, fully separate** sign-in system: other cookie, session table, tokens and rate limits.
- In this phase customers get APIs only. Storefront pages come later.

### Store owner
- A new store's owner gets an invitation email from the setup call, with a link to set their own password.
- Older stores get their owner with `bin/cake user invite-owner`.

### Platform super admin
- The platform super admin (Onboarding app) manages any store's admins from a new **Store admins** tab. It works through signed server-to-server calls and is recorded in the store's audit log.
- This is the interim design you confirmed (P3-D7).

### Role management (Addenda A and B, requested after the first review)
- **Only the Super Admin (Owner) role is built in** (P3-D12). It always has every permission and can't be changed.
- The Super Admin creates every other role on a **Roles** screen in the store admin, chooses its permissions, then **assigns it** to store admins (when inviting them, or by changing an admin's role). Roles can be renamed and re-permissioned at any time and deleted when no admin has them.
- Managing store admins and roles stays with the Super Admin only (P3-D10): the editor shows those permissions as "Super Admin only" and the server refuses them.
- The platform super admin can do the same from Onboarding's **Store roles** tab (P3-D11, interim like P3-D7).
- Existing stores: the 12 earlier built-in roles were removed (none was assigned to an admin); an assigned one would have become an ordinary role (P3-D13).
- Changes apply on the admin's next request and are audited with the permissions added and removed.

### Security behaviour
- Accounts lock after repeated failures, and each IP gets a limited number of attempts.
- Invitation and reset links are single-use and expire.
- Security events go to an audit log.
- A store's credentials, sessions and tokens are useless on another store, as the tests show.

## 2. Files

### Ecommerce: new

**Auth core (`src/Auth/`)**
- `Permission.php`, `RoleCatalog.php`, `Realm.php`, `TokenPurpose.php`
- `PasswordHasher.php`, `PasswordPolicy.php`, `EmailAddress.php`
- `TokenService.php`, `RateLimiter.php`, `AuditLogger.php`, `Actor.php`, `AuthNotifier.php`, `IdentityLoader.php`, `AuthServiceProvider.php`
- `Session/SessionStore.php`, `Authenticator/TenantSessionAuthenticator.php`

**Services**
- `src/Service/Auth/{LoginService, PasswordService, StaffAccountService, CustomerAccountService}.php`

**Policy and middleware**
- `src/Policy/RequestPolicy.php`
- `src/Middleware/{TenantHostOnlyMiddleware, RequireIdentityMiddleware}.php`

**Controllers**
- `src/Controller/Api/V1/AuthenticatedApiController.php`
- `src/Controller/Api/V1/Admin/{Auth, Staff, Roles, AuditEvents}Controller.php`
- `src/Controller/Api/V1/Customer/AuthController.php`
- `src/Controller/Api/Internal/V1/StaffController.php`

**Commands**
- `src/Command/UserInviteOwnerCommand.php`, `src/Command/TenantSessionsGcCommand.php`

**Mail**
- `src/Mailer/AuthMailer.php`, `src/Mailer/Transport/FileTransport.php`
- `templates/email/{html,text}/auth_{staff_invitation, password_reset, email_verification, password_changed}.php`
- `templates/layout/email/{html,text}/auth.php`

**Tables**
- `src/Model/Table/{Roles, RolePermissions, StaffUsers, StaffAuthTokens, StaffSessions, Customers, CustomerAuthTokens, CustomerSessions, AuditEvents}Table.php`

**Tenant migrations**
- `config/Migrations/Tenant/20261203200000_CreateRoles.php`
- `config/Migrations/Tenant/20261203200100_CreateStaffAuth.php`
- `config/Migrations/Tenant/20261203200200_CreateCustomerAuth.php`
- `config/Migrations/Tenant/20261203200300_CreateAuditEvents.php`

**Frontend**
- `frontend/src/modules/auth/{api.ts, useAuth.ts, AuthContext.tsx, AuthLayout.tsx, LoginPage.tsx, PasswordPages.tsx, AuthScreens.test.tsx}`
- `frontend/src/modules/staff/{api.ts, StaffPage.tsx, InviteDialog.tsx, StaffPage.test.tsx}`
- `frontend/src/shared/ui/Form.tsx`, `frontend/src/shared/url/token.ts`, `frontend/src/test/fakeServer.ts`

**Tests**
- `tests/TestSuite/AuthTestCase.php`
- `tests/TestCase/Auth/{RoleCatalogTest, PasswordTest, AuthSeparationAndIsolationTest}.php`
- `tests/TestCase/Routing/AuthRoutesTest.php`
- `tests/TestCase/Controller/Api/V1/Admin/{StaffAuthApiTest, StaffManagementApiTest}.php`
- `tests/TestCase/Controller/Api/V1/Customer/CustomerAuthApiTest.php`
- `tests/TestCase/Controller/Api/Internal/V1/StaffControllerTest.php`
- `tests/TestCase/Migrations/TenantAuthSchemaTest.php`

**Docs**
- `docs/AUTH_ARCHITECTURE.md`
- `docs/IMPLEMENTATION/PHASE_03_{PLAN, PLANNING_LOG, IMPLEMENTATION_LOG, RECORD}.md`

### Ecommerce: changed

**Config**

| File | Change |
|---|---|
| `composer.json` / `composer.lock` | `cakephp/authentication` 3.3.7, `cakephp/authorization` 3.5.3 |
| `config/app.php` | `Auth` block, `rate_limit` cache, mail transport file/SMTP, `skipLog` |
| `config/.env.example` | Phase 03 settings |
| `config/routes.php` | CSRF on `/api/v1`, admin and customer scopes, internal staff routes |

**Errors**

| File | Change |
|---|---|
| `src/Error/ErrorCode.php` | 4 new codes |
| `src/Error/ApiException.php` | headers, `rateLimited()` |
| `src/Error/ApiErrorMapper.php` | CSRF and plugin errors |
| `src/Error/AppExceptionRenderer.php` | applies `ApiException` headers |

**Tenancy and middleware**

| File | Change |
|---|---|
| `src/Middleware/RequestSignatureMiddleware.php` | signed `X-Platform-Actor` |
| `src/Tenancy/TenantMigrator.php` | role sync after migrations |
| `src/Tenancy/TenantScope.php` | `runForProvisioning()` |
| `src/Model/Table/TenantAwareTable.php` | opens the tenant connection before the locator needs it (bug fix) |

**Controllers, app wiring and templates**

| File | Change |
|---|---|
| `src/Controller/Api/Internal/V1/TenantsController.php` | owner block in setup |
| `src/Controller/SpaController.php` + `templates/layout/spa.php` | CSRF meta tag, `no-store` |
| `src/Application.php` | DI registrations |

**Frontend**

| File | Change |
|---|---|
| `frontend/src/shared/api/client.ts` (+ test) | CSRF header, POST/PATCH, 401 event, field errors |
| `frontend/src/shared/ui/StateViews.tsx` | `ForbiddenState` |
| `frontend/src/app/{routes.tsx, AdminLayout.tsx}` | auth routes and guards, permission-based navigation, user menu |

**Tests**

| File | Change |
|---|---|
| `tests/bootstrap.php` | rate-limit cache, debug mail transport, http links |
| `tests/TestSuite/TestTenants.php` | migrate, emptySchema, truncate, pdo |
| `tests/TestCase/Controller/Api/V1/HealthControllerTest.php` | CSRF now on `/api/v1` |
| `tests/TestCase/Controller/Api/Internal/V1/TenantsControllerTest.php` | setup test |

**CI and docs**

| File | Change |
|---|---|
| `.github/workflows/ci.yml` | owner invite + sessions-gc smoke test; fixed a broken line continuation from Phase 02 in the provisioner step |
| Docs | SECURITY, API_STANDARDS, DATABASE_DESIGN, DATABASE_RELATIONSHIPS, REGISTRY_CONTRACT (§5, §11, new §12), TESTING_STRATEGY, DEPLOYMENT, DEPENDENCIES, ARCHITECTURE, TENANT_ARCHITECTURE, README |

### Onboarding (`../onboardai-cake`, uncommitted on top of `1d53e90`)

**New**
- `src/Service/Registry/StoreAdminsService.php`
- `src/Controller/Admin/StoreAdminsController.php`
- `templates/element/AdminStore/tab_store_admins.php`
- `tests/TestCase/Service/Registry/StoreAdminsServiceTest.php`

**Changed**

| File | Change |
|---|---|
| `src/Service/Registry/EcommerceRegistryClient.php` | `setup($uuid, $owner)`, `staff*()`, signed actor, GET/PATCH |
| `src/Service/TenantDBCloneService.php` | owner in the setup call |
| `src/Controller/Admin/AdminStoreController.php` | edit loads the tab for super-admin |
| `templates/Admin/AdminStore/edit.php` | the tab |
| `config/routes.php` | 3 routes |
| `tests/TestCase/Service/Registry/EcommerceRegistryClientTest.php` | 4 new tests |
| `docs/20-build-progress.md` | progress entry |

### Local environment (not in git)
- `config/.env`: the non-secret Phase 03 dev values were appended.
- `webroot/build`: rebuilt.

## 3. Migrations and schema

- **4 tenant migrations, 9 tables**:
  - `roles`, `role_permissions`
  - `staff_users`, `staff_auth_tokens`, `staff_sessions`
  - `customers`, `customer_auth_tokens`, `customer_sessions`
  - `audit_events`

  Full schema in [DATABASE_DESIGN.md §6](../DATABASE_DESIGN.md).
- **Applied** to the dev stores alpha, beta, gamma and delta with `bin/cake tenant migrate --all`. After Addendum B each has only the Super Admin role (6 permissions); the 12 earlier roles were removed by `sync()`.
- **Reversible**: migrate → rollback to 0 → migrate is tested on `tnt_testbeta` (`TenantAuthSchemaTest`).
- **No core-database migrations** in this phase.

## 4. APIs and permissions

Full lists: [API_STANDARDS.md §9–10](../API_STANDARDS.md) and [REGISTRY_CONTRACT.md §11–12](../REGISTRY_CONTRACT.md).

**Store admins**: `/api/v1/admin`
- `auth/login`, `logout`, `me`, `password/forgot|reset|change`, `invitation/accept`
- `staff` (list, invite, change, resend), `roles`, `audit-events`

**Customers**: `/api/v1/customer/auth/`
- `register`, `verify-email`, `resend-verification`
- `login`, `logout`, `me`, `password/forgot|reset`

**Platform** (signed, platform host only)
- `GET|POST /api/internal/v1/tenants/{uuid}/staff`
- `PATCH /api/internal/v1/tenants/{uuid}/staff/{staffUuid}`
- `POST /api/internal/v1/tenants/{uuid}/staff/{staffUuid}/resend-invitation`
- `GET /api/internal/v1/tenants/{uuid}/roles`
- Setup now accepts `owner`.

**Permissions**
- `staff.view`, `staff.manage`, `roles.view`, `audit.view` are reserved for Super Admin (Owner).
- `account.self` is for every store admin.
- Every admin route declares `_permission`. Routes without one are denied, and a test enforces this.

**New error codes**
- `INVALID_CREDENTIALS`
- `EMAIL_NOT_VERIFIED`
- `INVALID_TOKEN`
- `CSRF_TOKEN_MISMATCH`

## 5. Frontend

**Screens**
- Login
- Forgot password
- Reset password, which reads the `#token` from the link and removes it from the address bar and history
- Accept invitation
- Change password
- Store admins: list with search, status and role filters, and pagination; invite dialog; change role; disable or enable; resend invitation

**Behaviour**
- An admin who is not signed in is sent to `/login?next=…`. Redirects are same-app only.
- The menu shows "Store admins" only to Super Admins. Opening it directly without permission shows "Not allowed".
- Every form field has a label, errors are linked to their fields, and an error summary gets focus.
- The invite dialog takes focus when it opens, Escape closes it, and focus returns afterwards.

## 6. Tests and exact results (2026-12-03, local)

**Ecommerce backend**
- `REQUIRE_TENANT_DB_TESTS=1 vendor/bin/phpunit`: **OK (250 tests, 1287 assertions)** (after Addendum B).
- That is 71 new tests (11 of them for role management) plus the updated Health, setup, route and schema tests.
- PHPStan level 8: **No errors**.
- PHPCS (`src tests config/Migrations`): **clean**.
- `scripts/ci/check-no-secrets.sh`: **No secrets detected**.

**Ecommerce frontend**
- vitest: **28 passed** (16 new, 3 of them for the Roles screen).
- `tsc -b`: clean.
- `oxlint --deny-warnings`: clean.
- Production build: OK.

**Onboarding**
- Service tests: **40 passed** (7 new).
- Full suite: 48 tests, with only the **5 `PagesControllerTest` failures that were already there**.
- PHPStan: no new findings, except the `$this->Authentication` property access that every existing admin controller there also has.

**Manual checks through Apache**

On `alpha.shopify.local`:
- A request without the CSRF token gets 403.
- Accepting the owner invitation works, and using the same token again gets 400.
- A wrong password gets the generic 401.
- Login sets the session cookie, and `me` returns the role and permissions.
- The store admin list is paginated.
- The staff cookie gets 401 on customer routes and on the beta store.
- The platform host returns 404 for admin routes.
- The `/admin/login` page's meta token works for login.
- The audit log lists the logins.

In Onboarding:
- Signed in as `super@gmalai.com`, the **Store admins** tab for delta shows the 13 roles. Inviting `client@test.local` as Super Admin works, and is audited in `tnt_delta` as `platform / 19 / staff.invited`.
- Signed in as `admin@test.local`, there is no tab, and a direct POST gets 403 with nothing created.

## 7. Acceptance criteria (phase brief)

| Criterion | Status | Evidence |
|---|---|---|
| Unauthenticated users can't reach protected APIs | Met | `StaffAuthApiTest::testProtectedEndpointsNeedASession`, customer tests, `AuthRoutesTest` (every route declares `_permission`) |
| Users can't act outside their permissions | Met | `StaffManagementApiTest` (store-created roles, incl. one with every non-reserved permission, × 6 endpoints → 403; `RoleManagementApiTest` for the role endpoints), rules: self-change, last Super Admin, only a Super Admin grants Super Admin, disable/role change signs out |
| Store A users can't sign in to or access store B | Met | `AuthSeparationAndIsolationTest` on real `tnt_testalpha`/`tnt_testbeta`: credentials, session cookies, a copied session row, and reset tokens from A are all refused on B; the same email can be different users in each store |
| Reset tokens are time-limited and single-use | Met | expiry after 60 min / 72 h, second use refused, newer link invalidates older, only the hash stored, wrong purpose / realm / store refused |
| Login and reset abuse protection | Met | lockout after 5 failures (also with the right password), doubling lock, IP limit 429 + `Retry-After`, same message for every failure, dummy-hash timing guard, forgot/register limits |
| Authorization tests, positive and negative | Met | allowed and denied for every staff, roles and audit endpoint; CSRF; session rotation; idle and absolute expiry; revoke-all |
| Store admins and customers fully separate (P3-D6) | Met | cookies and sessions don't cross, tokens don't cross, lockouts don't cross, the same email is two accounts, each route writes only its own session table |
| Only super admins manage store admins (P3-D5) | Met | reserved permissions; platform API tests (signed actor, tampering refused, store host 404, last-Super-Admin rule applies); Onboarding tab super-admin only (checked manually) |

### Addenda A and B files
- Ecommerce new: `src/Service/Auth/RoleService.php`, `src/Controller/Api/Internal/V1/{RolesController, PlatformActorTrait}.php`, `config/Migrations/Tenant/20261203210000_AddRoleCustomization.php` and `20261203220000_DropRoleCustomization.php`, `frontend/src/modules/roles/{api.ts, RolesPage.tsx, RoleDialog.tsx, RolesPage.test.tsx}`, `tests/TestCase/Controller/Api/V1/Admin/RoleManagementApiTest.php`.
- Ecommerce changed: `Permission` (catalog metadata, `roles.manage`), `RoleCatalog` (Super Admin only; `sync()` cleans up former built-in roles), `Actor::canManageRoles()`, `Admin/RolesController` (create, list, edit, delete, permission catalog), internal `StaffController` (shared actor trait; roles moved), `StaffAccountService` (`roles()` removed), routes, `Application.php`, SPA navigation/routes/client, tests (routes, schema, platform), docs.
- Onboarding new: `templates/element/AdminStore/tab_store_roles.php`; changed: client (`role*()`, DELETE), `StoreAdminsService`, `StoreAdminsController`, routes, edit page, client test, progress doc.
- Through Apache: Onboarding Store roles tab on delta (only Super Admin listed; create / rename / delete audited as platform; a new role is offered in the invite picker; reserved refused; `admin` role 403).

## 8. Outstanding issues, limitations, deferred items

Plan deviations D1–D11 are in the [implementation log](PHASE_03_IMPLEMENTATION_LOG.md). The main ones:

| ID | Deviation |
|---|---|
| D1 | The app uses its own tenant-DB session store instead of a PHP session handler. Behaviour is the same. |
| D3 | Customer register returns 202, not 201, so it can't reveal whether an email exists. |
| D10 | The CSRF token comes from a meta tag; the cookie stays HttpOnly. |

**Waiting on you**
- **Platform super admin flow**: interim design (P3-D7). You will describe the final flow later.
- **Delta's owner**: invited as `client@test.local` through the new tab. The set-password email is the newest `.eml` in `shopify/tmp/mail/`. Opening its link at `http://delta.shopify.local/admin/accept-invitation#token=…` activates the owner.
- **Alpha's owner**: `owner@alpha.test` was created and activated during the manual check. Its password was set by me for testing only; reset it or ignore it. Beta and gamma have no owner yet: use `bin/cake user invite-owner` or the Onboarding tab.

**Limitations**
- **Rate limits and lockout counters are per server** (file cache). Move them to Redis before running more than one web server.
- **Roles**: today the only permission a created role can be given is "Own account"; module permissions arrive with later phases (from Phase 04) and appear in the editor automatically. Only Super Admin gets new permissions automatically; the Super Admin grants them to the other roles.
- **Email** is sent synchronously and uses files in development. Production needs SMTP. A mail queue comes in Phase 23.
- **Customer screens** (storefront) don't exist yet. Customer email links point to `/account/...` pages that later phases will add.
- **Audit-log retention** policy is not decided yet (suggested for Phase 25).
- **Not in this phase**: MFA/SSO, API tokens for POS and mobile, customer profiles, dealer users.
- **Push needed**: ecommerce `main` is 4 commits ahead plus this phase's changes, so CI hasn't run on them. The CI fix (provisioner step continuation) only takes effect after a push.

## 9. What Phase 04 can rely on

- `useAuth()` and `can(permission)` in the SPA, and `RequireAuth` / `RequirePermission` route guards.
- On the server, routes are protected by declaring `_permission`.
- `Permission` and `RoleCatalog` for adding module permissions. Do not grant reserved ones.
- `AuditLogger` and `Actor` for recording admin actions.
- `AuthTestCase` for HTTP tests against real store databases.
- Paginated list responses (`meta.pagination`).
- Every store database has roles, store admins and an audit log.

## 10. Confirmation

Phase 03 is implemented, the tests above pass, CI is green, and the user approved it on 2026-12-03.

Committed: ecommerce `2a65083`, `3fa5ae6`, `43d4099` (pushed up to `3fa5ae6` by the user); Onboarding `69c770f` (local only).
