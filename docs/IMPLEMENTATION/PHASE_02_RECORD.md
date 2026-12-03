# Phase 02 — Completion Record

**Phase:** Tenant resolution & tenant DB connection manager · **Status:** Complete — approved by the user 2026-12-03
Plan: [PHASE_02_PLAN.md](PHASE_02_PLAN.md) · Decisions: [PHASE_02_PLANNING_LOG.md](PHASE_02_PLANNING_LOG.md) · Step log: [PHASE_02_IMPLEMENTATION_LOG.md](PHASE_02_IMPLEMENTATION_LOG.md)

## 1. Summary

- Every request is matched to a store **only** from its `Host` header, using the ecommerce app's own encrypted copy of the tenant registry. Unknown hosts get 404. Stores that are provisioning, in error or suspended get 503 with `Retry-After`. Terminated stores look like unknown ones (404).
- Each store has its own database `tnt_<websitename>[_N]` with two MySQL accounts: `_app` (row access only, used by requests) and `_mig` (schema changes, used only by `tenant migrate`). The connection opens on first use, is checked against the expected database name, and is always released and cleared at the end of the request or job.
- The Onboarding app sends tenant changes as **HMAC-signed pushes** to an internal API. That API exists only on the platform host, rejects replayed requests, ignores out-of-order pushes, and refuses a host that already belongs to another store.
- The Onboarding app (`../onboardai-cake`) now uses the same naming rule and the two-account split, and pushes signed updates through an outbox, a queue job and a resync command. It is under local git, and its baseline commit is the app exactly as found.
- Local dev stores: alpha and beta (created with `tenant provision-dev`), gamma (Onboarding code path, scratch E2E) and **delta, the first real store created through the Onboarding admin flow** (S3 folder → `tnt_delta` + accounts → push → ecommerce setup → automatic activation).
- Added after the first review (steps 13–14, user decisions P2-D9…D12):
  - Ecommerce is now Onboarding's tenant-setup service: signed `POST /api/internal/v1/tenants/{uuid}/setup` runs the tenant migrations with the `_mig` account. The external `api.b3c2.com` service is never called, and no owner data is sent.
  - Onboarding base domain is `shopify.local`, and stores become `active` automatically when every provisioning step succeeds.
  - Onboarding store page padding fix.

## 2. Files

**Ecommerce: new**
- `src/Tenancy/`:
  - `CredentialCipher`, `HostNormalizer`, `TenancyFactory`
  - `TenantContext`, `TenantContextHolder`, `TenantConnectionManager`
  - `TenantDatabaseNamer`, `TenantDbCredentials`, `TenantScope`, `TenantStatus`, `TenantStatusPolicy`
  - `Registry/{TenantRegistryInterface, DatabaseTenantRegistry, CachedTenantRegistry, TenantRecord, TenantRegistryWriter}`
  - `Provisioning/DevTenantProvisioner`
  - `Exception/*` (state exceptions, registry and cipher errors)
- `src/Middleware/{TenantResolutionMiddleware, RequestSignatureMiddleware, PlatformHostOnlyMiddleware}.php`
- `src/Controller/Api/V1/TenantController.php`, `src/Controller/Api/Internal/V1/TenantsController.php`
- `src/Command/{TenantProvisionDevCommand, TenantMigrateCommand, TenantListCommand}.php`
- `src/Model/Table/{TenantAwareTable, TenantsTable, TenantDomainsTable, IdempotencyKeysTable}.php`
- `src/Service/Health/TenantDatabaseHealthCheck.php`
- `config/Migrations/20261203100000_CreateTenants.php`, `…100100_CreateTenantDomains.php`
- `templates/layout/tenant_state.php`, `templates/TenantState/{not_found, setting_up, unavailable}.php`
- `resources/psl/public_suffix_list.dat`
- `scripts/sql/phase02_create_tenant_provisioner.sql`
- Frontend: `frontend/src/modules/tenant/{api.ts, StoreCard.tsx, StoreCard.test.tsx}`, `frontend/src/test/mockApi.ts`
- Tests:
  - `tests/TestCase/Tenancy/*` (8 files)
  - `tests/TestCase/Controller/TenantHttpTest.php`, `…/Api/Internal/V1/TenantsControllerTest.php`
  - `tests/TestCase/Migrations/TenantRegistrySchemaTest.php`
  - `tests/TestSuite/{TestTenants, FakeTenantRegistry, CallbackHandler}.php`
  - `tests/Fixture/{Tenants, TenantDomains, IdempotencyKeys}Fixture.php`
- Docs: `docs/REGISTRY_CONTRACT.md`, `docs/DEPENDENCIES.md`, this record and the implementation log

**Ecommerce: changed**
- `src/Application.php`: middleware order and DI services
- `config/app.php`: `Tenancy` block, `tenant_registry` cache, `skipLog`
- `config/routes.php`: `/api/v1/tenant` and the internal API scope
- `config/.env.example`
- `src/Error/{ErrorCode, AppExceptionRenderer}.php`
- `src/Log/Formatter/RedactingJsonFormatter.php`: adds `tenant_uuid` and more redaction keys
- `src/Controller/SpaController.php`: requires a tenant
- `deploy/apache/shopify.local.conf`: `ServerAlias *.shopify.local`
- `.github/workflows/ci.yml`
- `tests/bootstrap.php`, `ApplicationTest`, `SpaControllerTest`
- Frontend: `SystemStatusPage.tsx` and its test
- Docs: `ARCHITECTURE`, `TENANT_ARCHITECTURE` (rewritten), `DATABASE_DESIGN`, `DATABASE_RELATIONSHIPS`, `API_STANDARDS`, `SECURITY`, `DEPLOYMENT`, `TESTING_STRATEGY`, `README`
- `composer.json/lock`: adds `jeremykendall/php-domain-parser`

**Ecommerce: removed**
- `src/Middleware/HostHeaderMiddleware.php`, replaced by tenant resolution.

**Onboarding (`../onboardai-cake`, uncommitted on top of baseline `4621897`)**
- New:
  - `src/Service/Registry/{TenantDatabaseNamer, RegistryPayloadBuilder, EcommerceRegistryClient, RegistrySyncService}.php`
  - `src/Job/PushTenantRegistryJob.php`, `src/Model/Behavior/RegistrySyncBehavior.php`, `src/Command/RegistryResyncCommand.php`
  - `src/Model/{Table/RegistrySyncStatesTable, Entity/RegistrySyncState}.php`
  - migration `20261203120000_CreateRegistrySyncStates.php`
  - `resources/psl/`
  - tests `tests/TestCase/Service/Registry/*` (3 files)
- Changed:
  - `src/Service/TenantDatabaseService.php`
  - `src/Model/Table/{Stores, StoreDomains, Tenants}Table.php`
  - `config/app.php`, `config/app_local.example.php`, `composer.json/lock`
  - `docs/08-services-tenant-provisioning.md`, `docs/20-build-progress.md`

**Outside both repos**
- Apache `conf/extra/httpd-vhosts.conf`: `ServerAlias *.shopify.local` (backup `httpd-vhosts.conf.bak-2026-12-03-phase02`).
- MySQL: dev-only account `ecom_provisioner`; databases `tnt_alpha`, `tnt_beta`, `tnt_gamma`, `tnt_testalpha` and `tnt_testbeta`, each with `_app` and `_mig` accounts.

## 3. Migrations and schema

| Migration | Result |
|---|---|
| `CreateTenants`: uuid and db_name unique, status indexed, passwords stored as `v1:` ciphertext | migrate → rollback ×2 → migrate OK (core dev); built into the test DB by the Migrator |
| `CreateTenantDomains`: host unique across all tenants, FK RESTRICT | same |
| Onboarding `CreateRegistrySyncStates` (outbox) | migrate → rollback → migrate OK on `enroll_cake` |
| Tenant migrations (`config/Migrations/Tenant`, still empty) | `tenant migrate --all` ran with each store's `_mig` account (creates the migrations log table) |

## 4. APIs and permissions

| Endpoint | Host | Auth | Notes |
|---|---|---|---|
| `GET /api/v1/tenant` | store host | public (until Phase 03) | name, status, host, primary host; no DB details; 404 on the platform host |
| `GET /api/v1/health/ready` | any | public | adds `tenant_database` on store hosts |
| `PUT /api/internal/v1/tenants/{uuid}` | platform host only | HMAC (±300 s, single-use nonce, key rotation) | 200 applied / ignored_stale · 401 · 409 · 422 |
| `/admin`, `/admin/*` | store host only | none yet (Phase 03) | 404 on the platform host |

New error codes: `TENANT_NOT_FOUND`, `TENANT_UNAVAILABLE`, `TENANT_SUSPENDED`, `INVALID_SIGNATURE`.

## 5. Frontend

- The admin System Status page has a **Store** card fed by `/api/v1/tenant`. It has loading, store, "no store at this address" and error-with-retry states.
- Readiness rows are labelled "Platform database" and "Store database".
- Server-rendered state pages ("Store not found", "being set up", "temporarily unavailable"): no JavaScript, `noindex`, dark-mode aware.

## 6. Tests and exact results (2026-12-03, local)

| Check | Result |
|---|---|
| PHPUnit (ecommerce) | **179 tests, 595 assertions, OK** (Phase 01: 58 → +121) |
| PHPCS (ecommerce `src tests config/Migrations`) | 0 errors, 0 warnings |
| PHPStan level 8 (ecommerce) | No errors |
| Frontend: oxlint / `tsc -b` / Vitest / build | exit 0 / exit 0 / **12 passed** / built |
| Secrets check | No secrets detected |
| Onboarding PHPUnit | **33 new tests pass**; 5 failures in `PagesControllerTest`, identical on the untouched baseline commit |
| Onboarding PHPStan L8 (new files) | clean; `TenantDatabaseService` has the same 10 findings as baseline |
| Live (dev server + `Host` headers) | alpha/beta/gamma → own store; platform `/api/v1/tenant` 404; unknown 404; `/admin` 200 on stores, 404 elsewhere; spoofed `X-Forwarded-Host`/`X-Tenant-Id`/`?tenant=` ignored; `Host: evil_host` → 400; ready on a store host → `tenant_database` ok |
| Cross-app E2E | Onboarding code created `tnt_gamma` + accounts → signed push to Apache `http://shopify.local` → applied; wrong secret → 401 `INVALID_SIGNATURE` |

CI was updated (provisioner account, required tenant DB tests, smoke test of the `tenant` commands) but **has not run yet**: nothing is pushed.

## 7. Acceptance criteria (phase brief)

| Criterion | Evidence |
|---|---|
| Two tenants resolve to different DBs | `TenantIsolationTest::testTwoTenantsResolveToDifferentDatabases`: real `tnt_testalpha`/`tnt_testbeta`, each through its own `_app` account; live alpha/beta/gamma |
| Unknown domains rejected | `testUnknownHostIsRejectedWithoutOpeningATenantConnection`, `TenantHttpTest::testUnknownHostApiAndHtml` |
| Suspended-tenant policy enforced | `TenantHttpTest::testSuspendedStoreIsBlockedEverywhere` (API, admin, readiness), provisioning/error/terminated tests, `TenantStatusPolicyTest`, push test "suspension takes effect on the next request" |
| No cross-tenant context leakage | alpha→beta→alpha in one process; exception mid-request; `TenantScope` sequential, exception and nesting tests; grant test (runtime account denied on the other DB and denied DDL); spoofing tests |
| Registry outage behaviour safe and documented | `CachedTenantRegistryTest` (60 s / 30 s / 10 min stale-if-error, then fail closed; unknown hosts never stale), `testRegistryOutageWithoutCacheFailsClosed`; `TENANT_ARCHITECTURE.md` §6 |
| No tenant secrets in logs or responses | `testBadTenantCredentialsGive503AndNoSecretsInLogs` (log capture: no password, no ciphertext), response scans in `TenantHttpTest`, `CredentialCipherTest`, redaction keys, `__debugInfo` redaction |

## 8. Outstanding issues, limitations, deferred items

1. **User actions needed (admin):** restart Apache (service `Apache_php8`) and add `127.0.0.1 alpha.shopify.local`, `beta.shopify.local` and `gamma.shopify.local` to the Windows hosts file. Until then, store hosts work through `bin/cake server` with a `Host` header.
2. **To enable Onboarding pushes for real:**
   - Set `Ecommerce.registry` (`url` = `http://shopify.local`, `keyId`/`secret` = the pair in ecommerce `REGISTRY_PUSH_KEYS`) in Onboarding's `app_local.php`.
   - Run a queue worker (`bin/cake queue worker`).
   - Schedule `bin/cake registry resync --due` every minute.
3. Onboarding findings, reported and not changed:
   - `TenantService::buildDb()` stores Onboarding's **own** DB credentials as a placeholder in `tenants.db`. They are never pushed.
   - There are 12 Composer advisories in twig and symfony packages.
   - The 5 `PagesControllerTest` failures already existed.
4. Onboarding's existing schema path (template clone or external tenant-setup service) is unchanged and now runs with the `_mig` account. Replacing it with ecommerce-built schemas is a later decision (the "full replacement" option, not chosen).
5. `GET /api/v1/tenant` stays public until Phase 03.
6. File cache invalidation only reaches one server; switch to Redis before running more than one web server.
7. `cacheMetadata` is off for the `tenant` connection; revisit when tenant tables exist (Phase 04+).
8. Under Git Bash on this machine, vitest fails intermittently (environment quirk). Run frontend tests from PowerShell. CI on Linux is the reference.
9. The Dependabot react-router PR from Phase 01 still needs `@dependabot rebase` and review.

## 9. What Phase 03 can rely on

- Tenant context is available everywhere: `TenantContextHolder::require()` and the `tenant` request attribute.
- `TenantAwareTable` for tenant tables, the tenant migrations folder and runner, and `TenantScope` for jobs.
- The platform/store host split: auth for store admins belongs on store hosts, and platform admin is a separate concern.

## 10. Confirmation

Phase 02 is implemented, verified locally, committed (ecommerce `1a4b738`, `8976215`; Onboarding `523f785`, `1d53e90` on baseline `4621897`) and **approved by the user on 2026-12-03**. At approval time the ecommerce commits were not yet pushed, so the updated CI had not run. Phase 03 has not started.
