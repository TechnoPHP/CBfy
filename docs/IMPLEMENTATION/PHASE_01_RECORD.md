# Phase 01 — Completion Record

**Phase:** 01 Foundation & repository architecture · **Implemented:** 2026-12-02 · **Status:** Complete. Approved by user 2026-12-02; CI green on GitHub (run 46891117431, commit acc8f77)
Plan: [PHASE_01_PLAN.md](PHASE_01_PLAN.md) · Step-by-step log: [PHASE_01_IMPLEMENTATION_LOG.md](PHASE_01_IMPLEMENTATION_LOG.md)

## 1. Summary

The repository went from docs-only to a working CakePHP 5.4.5 + React 19/TypeScript + Bootstrap 5.3 application:
- env-driven configuration with a production safety guard
- a versioned JSON API with a standard envelope, stable error codes and request ids
- structured, redacted logs; liveness/readiness endpoints
- separate core/tenant migration sets with the first core migration
- least-privilege DB accounts, an admin SPA shell with a System Status screen
- tests, static analysis, CI, and the documentation set

## 2. Files

**Created (backend):**
- `src/Core/EnvironmentGuard.php`, `src/Core/RequestContext.php`
- `src/Middleware/RequestIdMiddleware.php`
- `src/Error/{ErrorCode, ApiException, ApiErrorMapper, AppExceptionRenderer}.php`, `src/Http/ApiResponse.php`
- `src/Log/Formatter/RedactingJsonFormatter.php`
- `src/Service/Health/{HealthCheckInterface, HealthCheckResult, DatabaseHealthCheck, HealthCheckService}.php`
- `src/Controller/Api/V1/{ApiController, HealthController}.php`, `src/Controller/SpaController.php`
- `src/View/Helper/ViteHelper.php`, `templates/layout/spa.php`, `templates/Spa/admin.php`

**Created (frontend):**
- `frontend/` (Vite config, `package.json`, tsconfig)
- `src/main.tsx`, `src/app/{AdminLayout, routes}.tsx`
- `src/shared/api/client.ts`, `src/shared/ui/StateViews.tsx`
- `src/modules/system/{api.ts, SystemStatusPage.tsx}`
- `src/styles/app.scss`, `src/test/setup.ts`, plus 2 test files

**Created (database, ops, docs):**
- DB/ops: `config/Migrations/20261202120000_CreateIdempotencyKeys.php`, `config/Migrations/Tenant/README.md`, `scripts/sql/phase01_create_core_databases.sql`, `scripts/ci/check-no-secrets.sh`, `deploy/apache/shopify.local.conf`, `.github/workflows/ci.yml` (rewritten), `.github/PULL_REQUEST_TEMPLATE.md`
- Tests: 10 new PHP test files under `tests/TestCase/` (listed in §6)
- Docs: `ARCHITECTURE.md`, `TENANT_ARCHITECTURE.md`, `DATABASE_DESIGN.md`, `DATABASE_RELATIONSHIPS.md`, `API_STANDARDS.md`, `SECURITY.md`, `DEPLOYMENT.md`, `TESTING_STRATEGY.md`, `ADR/0001-foundation-stack.md`, `IMPLEMENTATION/{PHASE_01_INSPECTION_LOG, PHASE_01_PLAN, PHASE_01_IMPLEMENTATION_LOG, PHASE_TRACKER, PHASE_01_RECORD}.md`

**Modified from the CakePHP skeleton:**
- Config: `config/app.php` (datasources, error renderer, skipLog, logging, Vite), `config/app_local.example.php`, `config/.env.example`, `config/bootstrap.php` (guarded dotenv, EnvironmentGuard), `config/routes.php`
- App: `src/Application.php`, `composer.json` (metadata, PHPStan, scripts), `.gitignore`, `.github/dependabot.yml`, `README.md`, `tests/TestCase/ApplicationTest.php`

**Removed:** `psalm.xml`, `.github/workflows/stale.yml`, `.github/ISSUE_TEMPLATE.md`, Vite demo files.
**Moved:** `docs/phases/` → `docs/claude-spec/phases/`.
**Local only (git-ignored):** `config/.env` (generated DB passwords + salt), `config/app_local.php`, `webroot/build/`.

## 3. Migrations and schema

| Migration | DB | Result |
|---|---|---|
| `20261202120000_CreateIdempotencyKeys` | `ecommerce_core_dev` | migrate ✔ → rollback ✔ (status `down`) → migrate ✔ (status `up`) |

Schema verified with `SHOW CREATE TABLE` (see `DATABASE_DESIGN.md`).

Database accounts were created with `scripts/sql/phase01_create_core_databases.sql`, using root once for setup only:
- `ecom_app`: DML on dev. A `CREATE TABLE` attempt was denied with `ERROR 1142`.
- `ecom_migrator`: DDL + DML on dev and test.

## 4. APIs and permissions

| Method | Path | Auth | Verified |
|---|---|---|---|
| GET/HEAD | `/api/v1/health/live` | public | 200 envelope |
| GET/HEAD | `/api/v1/health/ready` | public | 200 against the real DB; 503 `SERVICE_UNAVAILABLE` when a check fails |
| any | unknown `/api/*` | — | 404 `NOT_FOUND` JSON |
| wrong verb | health routes | — | 405 + `Allow: GET, HEAD` |

No permissions exist yet (auth is Phase 03). Both endpoints are intentionally public and reveal no internals.

## 5. Frontend

- `/admin` SPA shell, served by CakePHP with hashed Vite assets.
- System Status screen (`/admin/system`) with loading, ready, degraded (503), error + retry, and empty states.
- Shared API client and state components.
- Responsive Bootstrap layout, skip link, ARIA live regions, table caption.

## 6. Tests and exact results (2026-12-02, local)

| Check | Result |
|---|---|
| PHPUnit 13.4.8 (PHP 8.4.3, MySQL 8.4) | **OK (58 tests, 186 assertions)** |
| PHPCS (CakePHP standard, src + tests) | **clean** |
| PHPStan level 8 | **No errors** |
| Vitest | **9 passed (2 files)** |
| `tsc -b` (strict) | **OK** |
| oxlint (`--deny-warnings`) | **OK** |
| `npm run build` | **OK** (JS 100 kB gzip, CSS 31 kB gzip) |
| Secrets check | **No secrets detected**; also verified it catches a planted secret |
| Migrations | migrate / rollback / migrate **OK** |
| Manual end-to-end (`bin/cake server`) | ready 200 with real DB, `/admin/system` 200, request id echoed, spoofed id replaced |

PHP test files:
- Core/EnvironmentGuard, Middleware/RequestIdMiddleware, Error/ApiErrorMapper
- Log/Formatter/RedactingJsonFormatter, Service/Health/HealthCheckService, Service/Health/DatabaseHealthCheck
- Controller/Api/V1/HealthController, Controller/SpaController, View/Helper/ViteHelper
- Migrations/IdempotencyKeysSchema
- Updated: ApplicationTest. Unchanged skeleton test: PagesControllerTest.

**CI on GitHub:** run 46891117431 (commit acc8f77). All four jobs passed.

## 7. Acceptance criteria

| Criterion | Status |
|---|---|
| Application starts in local development | ✔ via `bin/cake server` and Apache at http://shopify.local (vhost installed, health ready 200) |
| Frontend build succeeds | ✔ |
| DB connection works using environment configuration | ✔ readiness 200 and integration tests |
| Migrations run and roll back in a dev DB | ✔ |
| Automated test command runs, baseline tests pass | ✔ |
| No secrets committed | ✔ nothing committed yet; `.env`/`app_local.php` ignored; secrets check passes |
| Existing working functionality intact | ✔ no prior code; sibling projects untouched (read-only inspection); shared Apache config not modified |

## 8. Outstanding issues, limitations, deferred items

1. Committed and pushed to `origin` (TechnoPHP/CBfy) `main`.
2. Apache vhost `shopify.local` installed and verified (log step 17).
3. CI passes on GitHub (run 46891117431). The first run failed on a missing executable bit for `bin/cake`, fixed in acc8f77.
4. Readiness only checks the core DB. Tenant registry and queue checks will be added with those features.
5. Not yet implemented, by design:
   - rate limiting, auth, CSP/HSTS
   - `Idempotency-Key` handling service and cleanup job (the table exists)
   - queues/workers, Redis
6. Storefront SEO rendering strategy is undecided (needed before Phase 05).
7. The home page `/` is still the CakePHP welcome page (404 when debug is off) until the storefront phase.
8. DebugKit is enabled in development (as in the skeleton); it is excluded from production installs.
9. `@parcel/watcher` install script intentionally not approved.
10. No coverage driver installed locally.
11. Spec path inconsistency: README vs master on the tracker location. Followed the master (`docs/IMPLEMENTATION/`).

## 9. Dependencies for Phase 02

- User decisions on R1–R6 in `docs/TENANT_ARCHITECTURE.md`: tenant DB naming, per-tenant DML/DDL users, credential storage/encryption, migrations as the schema source of truth, signed onboarding→ecommerce API, and replacing `HostHeaderMiddleware` with registry-validated hosts.
- How the ecommerce app reads the tenant registry: direct read-only DB access to onboarding `master`, or an internal API.
- Local wildcard hostnames for tenant testing (`*.shopify.local`; Windows hosts files don't support wildcards, so this needs explicit entries or a local DNS).
- A second tenant fixture for isolation tests.

## 10. Confirmation

No Phase 02+ work was started: no tenant resolution, tenant connections, authentication, or business modules.
