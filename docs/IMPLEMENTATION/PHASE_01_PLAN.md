# Phase 01 — Implementation Plan: Foundation and Repository Architecture

**Status:** Draft, awaiting approval. No application code written.
**Inputs:** `MASTER_REQUIREMENTS.md`, `phases/PHASE_01_FOUNDATION.md`, inspection in `PHASE_01_INSPECTION_LOG.md`.

---

## 1. Starting point (summary of inspection)

| Area | Finding | Consequence |
|---|---|---|
| Repository | Only `docs/`. No code, not a git repo. | Greenfield scaffold. Nothing in this folder to preserve or regress. |
| PHP / CakePHP | PHP 8.4.3 local; no Cake app yet. Sibling apps use CakePHP **5.4.x**. | Use CakePHP 5.4.x on PHP ≥ 8.2 (8.4 locally). |
| React / Bootstrap | None in this repo. Node 24 / npm 11 available. `vacdo` uses Bootstrap 5.3 via npm. | New Vite + React + Bootstrap 5.3 setup. |
| Database | MySQL 8.4 running. No DB or credentials for this app. | Need dev/test databases and a dedicated non-root user. |
| Authentication | None here. Onboarding app has its own. | Out of scope (Phase 03). |
| Tenant code | None here. Onboarding app owns the tenant registry (`master.tenants`, `db` JSON, status 1–8), creates tenant DBs and calls an external "tenant service" (`/admin/tenant/setup`, `/admin/tenant/user/update`). | Phase 01 only fixes config/connection naming so Phase 02 can plug in. Several conflicts with master spec flagged in §9. |
| Services / API | None here. | Establish conventions from scratch. |
| Migrations | None here. Onboarding uses `cakephp/migrations` ^5. | Same plugin; two migration sets (core, tenant). |
| Tests | None here. Onboarding uses PHPUnit 11+, PHPStan L8, PHPCS CakePHP. | Mirror these. No coverage driver installed (no xdebug/pcov). |
| Deployment | No Docker, no gcloud locally. Onboarding has GitHub Actions. | GitHub Actions CI; GCP deployment documented, not automated, in Phase 01. |

## 2. Reuse

Nothing is reused as code from this folder (there is none). Reused **conventions** from `onboardai-cake` (same author, same stack):
- CakePHP 5.4 app skeleton layout, `config/app_local.php` + `config/.env` pattern.
- PHPStan level 8, PHPCS `CakePHP` ruleset, composer scripts `test`, `cs-check`, `cs-fix`, `check`.
- `cakephp/migrations` workflow, GitHub Actions + dependabot layout.
- Docs-as-living-record style (planned vs built).

Not reused: onboarding's raw `GRANT ALL` provisioning, Redis cache payload containing DB passwords (see §9).

## 3. Target repository structure

```text
shopify/                         (folder name kept; product name will NOT use "Shopify" — see D2)
├── bin/ config/ src/ templates/ tests/ webroot/   CakePHP 5.4 skeleton
├── config/
│   ├── app.php                  committed defaults, every secret read via env()
│   ├── app_local.example.php    committed template
│   ├── .env.example             committed template (no real values)
│   ├── Migrations/              CORE database migrations (non-tenant)
│   └── Migrations/Tenant/       TENANT database migrations (convention only in Phase 01; used from Phase 02)
├── src/
│   ├── Application.php          middleware: error → request-id → body parser → routing → (CSRF for web only)
│   ├── Controller/
│   │   ├── Api/V1/              versioned JSON controllers (thin)
│   │   └── AppController.php
│   ├── Middleware/RequestIdMiddleware.php
│   ├── Error/ApiExceptionRenderer.php      standard JSON error envelope
│   ├── Http/ApiResponse.php                success envelope helper
│   ├── Service/Health/HealthCheckService.php  (+ CheckInterface, DatabaseCheck)
│   └── Log/                     JSON log formatter + redaction of secret keys
├── frontend/                    React app (Vite)
│   ├── src/app/                 bootstrap, router, providers
│   ├── src/shared/              api client, ui components (Loading/Error/Empty states), hooks
│   └── src/modules/             one folder per business module (empty except `system/` in Phase 01)
│   → builds to webroot/build/ with manifest
├── tests/TestCase/{Controller/Api/V1,Service,Middleware,Error}/
├── .github/workflows/ci.yml
└── docs/                        see §8
```

## 4. Backend deliverables

1. **Scaffold**: `composer create-project cakephp/app:5.4.*`, PHP constraint `>=8.2`. Dev deps: phpunit, phpstan, cakephp-codesniffer, bake.
2. **Configuration & secrets**
   - All environment-specific values via `env()`: `APP_ENV`, `DEBUG`, `SECURITY_SALT`, `DATABASE_URL` / `DB_*`, `DB_TEST_*`, log level.
   - `config/.env` and `app_local.php` git-ignored; only `.example` files committed.
   - Production refuses to boot with `debug=true` or the default salt.
   - Datasources: `default` (core DB), `test` (core test DB). A `tenant` connection is **named and documented but not wired** (Phase 02).
3. **API conventions** (`/api/v1/...`)
   - Success: `{ "data": ..., "meta": { "request_id": "..." } }` (+ `pagination` for lists).
   - Error: `{ "error": { "code": "VALIDATION_FAILED", "message": "...", "details": {...}, "request_id": "..." } }`.
   - Fixed error-code catalogue (NOT_FOUND, VALIDATION_FAILED, UNAUTHENTICATED, FORBIDDEN, CONFLICT, RATE_LIMITED, INTERNAL_ERROR, SERVICE_UNAVAILABLE). No stack traces/SQL in non-debug responses.
   - `X-Request-Id` accepted if well-formed, else generated; echoed in response and logs.
   - JSON-only for `/api/*`; CSRF applies to cookie-based web routes, not to token-auth API routes (decided fully in Phase 03).
4. **Health endpoints**
   - `GET /api/v1/health/live` → 200, no dependencies checked (process up).
   - `GET /api/v1/health/ready` → 200/503; checks core DB connection with a short timeout. Response reveals check names and status only — never hosts, DB names or errors.
   - Unauthenticated (load-balancer use). Rate-limiting deferred to Phase 03 middleware, documented as limitation.
5. **Service organization**: controllers call services; services in `src/Service/<Module>/`; interfaces for anything with external I/O. Health is the reference example.
6. **Logging**: JSON lines to `logs/` (stdout option for GCP), fields `ts, level, message, request_id, channel`; formatter redacts keys matching password/secret/token/authorization/card/cvv.
7. **Migrations**
   - Core set in `config/Migrations`, tenant set in `config/Migrations/Tenant` (run via `--source Migrations/Tenant` against a given connection).
   - Naming `YYYYMMDDHHMMSS_VerbNoun.php`, every migration reversible or explicitly documented as irreversible.
   - Baseline migration: see decision **D4**.

## 5. Frontend deliverables

- Vite + React + Bootstrap 5.3 (npm, Sass import, no CDN) + React Router.
- Vite builds into `webroot/build/` with manifest; a Cake view helper injects hashed assets. Dev mode uses the Vite dev server with proxy to Apache for `/api`.
- Phase 01 screen: one **System Status** page (`/admin/system` placeholder route) that calls `/api/v1/health/ready` and shows loading, success, degraded and error states — exercises the API client, envelope parsing and shared state components. No login (Phase 03).
- Shared: `apiClient` (parses envelope, surfaces `request_id` on errors), `LoadingState`, `ErrorState`, `EmptyState`, layout shell. ESLint + Prettier.
- Storefront SEO (master §9) needs server-rendered pages. **Not built now**; ADR records the intended approach (Cake-rendered storefront templates with React islands, React SPA for admin) for approval before Phase 05.

## 6. Tests and quality gates

| Layer | Tests |
|---|---|
| Unit | ApiResponse envelope; exception → error-code mapping; log redaction; request-id validation; HealthCheckService with fake checks (all pass / one fails). |
| Integration | DatabaseCheck against `test` connection. |
| API | `/health/live` 200; `/health/ready` 200 and 503 (failing check injected); unknown route → 404 JSON envelope; 500 hides internals when debug=false; `X-Request-Id` echoed. |
| Migrations | Run → rollback → run on the dev core DB (scripted command, result recorded). |
| Frontend | Vitest + React Testing Library: status page renders each state; `npm run build` succeeds. |
| Static | PHPStan L8, PHPCS, ESLint. |
| Secrets | CI step greps for committed `.env`/`app_local.php`/key patterns. |

Commands: `composer check` (tests + cs), `composer stan`, `npm run build`, `npm test`, `npm run lint`. CI runs all on GitHub Actions with a MySQL 8.4 service container.
Tenant-isolation tests: not applicable in Phase 01 (no tenant switching); listed as Phase 02 requirement.

## 7. Database changes

- New MySQL databases: `ecommerce_core_dev`, `ecommerce_core_test` (names subject to **D3**).
- New MySQL user (e.g. `ecom_app`) with privileges **only** on those two DBs. Root is never used by the app.
- Tables: only `phinxlog` + whatever **D4** approves. No tenant business tables, no shared multi-tenant tables.

## 8. Documentation produced

`docs/ARCHITECTURE.md`, `TENANT_ARCHITECTURE.md` (planned design + onboarding contract findings), `DATABASE_DESIGN.md`, `DATABASE_RELATIONSHIPS.md` (skeletons marked *planned*), `API_STANDARDS.md`, `SECURITY.md`, `DEPLOYMENT.md` (local Apache vhost + GCP outline), `TESTING_STRATEGY.md`, `docs/ADR/0001-foundation-stack.md`, `docs/IMPLEMENTATION/PHASE_TRACKER.md`, `docs/IMPLEMENTATION/PHASE_01_RECORD.md` (completion report). Also move/copy phase briefs to match README path (see D5).

## 9. Risks and cross-application conflicts (to resolve by Phase 02, flagged now)

| # | Issue | Why it matters |
|---|---|---|
| R1 | Onboarding grants the tenant DB user `ALL PRIVILEGES`. | Master §4 requires restricted runtime credentials (no DDL at runtime). Needs a separate migration user vs runtime user. |
| R2 | Tenant DB names are `<slug>_db`, spec example is `ecommerce_tenant_0001`. | Slug-based names leak business names and change semantics if slug changes. Decide which wins. |
| R3 | Tenant schema created by cloning a template DB **and/or** by an external tenant-setup service. | Two sources of truth for schema. Ecommerce tenant migrations should be authoritative; template clone must be built from them. |
| R4 | Redis routing cache `tenant:<host>` stores DB passwords in plaintext. | Master §4/§10: credentials must be protected. Prefer ecommerce app fetching via authenticated internal API, encrypting at rest. |
| R5 | `/admin/tenant/setup` sends owner password hash + name over HTTP with only a `store-uuid` header. | Needs signed/authenticated server-to-server calls (master §3). |
| R6 | No local Redis/sodium extensions. | Sodium needed for credential encryption; enable in php.ini. |
| R7 | Single Apache serving PHP 7.4/8.4 by `-D` flag. | New app requires Apache started with `-D php8`. |
| R8 | Product/vhost naming with "Shopify". | Trademark — avoid in product name, namespaces, domains. |
| R9 | No coverage driver. | Can't report coverage; optional pcov install. |

## 10. Decisions requiring approval

| ID | Decision | Recommendation |
|---|---|---|
| D1 | Initialise git in this folder (master §5 requires VCS). Remote? | `git init`, branch `main`; you add the remote. |
| D2 | Local hostname / product name | Vhost `ecommerce.local` (+ later `*.ecommerce.local` for tenant subdomains). Folder stays `shopify`. PHP namespace `App`. |
| D3 | Dev DB credentials | You create user `ecom_app` + DBs, or authorise me to run the SQL with a root password you enter into `config/.env` yourself (never pasted in chat). |
| D4 | What Phase 01 migration proves run/rollback | No business tables. Options: (a) core-DB `idempotency_keys` table (genuinely needed later for retries/internal API); (b) migration pipeline proven only in test DB; (c) a reversible `app_meta` table holding schema/app version. Recommend **(a)**. |
| D5 | Spec path mismatch (`docs/phases/` vs `docs/claude-spec/phases/`) | Move phases under `docs/claude-spec/phases/` to match README prompts. |
| D6 | Frontend language | TypeScript (strict) recommended for a 25-phase codebase. |
| D7 | Phase 02 conflicts R1–R5 | No action in Phase 01; decide before Phase 02 planning. |
| D8 | Enable `extension=sodium` in `D:\Installations\php84\php.ini` | Yes (affects all PHP 8.4 sites; low risk). |

## 11. Implementation order (after approval)

1. git init + `.gitignore` + secrets scan → 2. Cake scaffold + config/env → 3. DB user/DBs + connection check → 4. API envelope, error renderer, request-id, logging → 5. Health service + endpoints → 6. Migration sets + baseline (D4), run/rollback/run → 7. Frontend scaffold + status page → 8. Tests, PHPStan, PHPCS, ESLint, build → 9. CI workflow → 10. Docs + tracker + completion report.
Each step is logged in `PHASE_01_INSPECTION_LOG.md` (renamed to implementation log on start).

## 12. Explicitly not in Phase 01

Tenant resolution or DB switching, authentication/authorization, any store/catalog/CMS/checkout/tax/order/payment code, rate limiting, queues/workers, GCP provisioning.

## 13. Decisions recorded (2026-12-02)

| ID | Answer |
|---|---|
| D2 | Local vhost **`shopify.local`** (user's choice). Folder `shopify`. Trademark note stands for any public product name/domain. |
| D3 | User runs the DB/user SQL script and sets the password in `config/.env` personally. |
| D4 | Baseline core migration: **`idempotency_keys`**. |
| D6 | Frontend in **TypeScript (strict)**. |
| D1, D5, D8 | Still open — assumed "yes" as recommended unless the user says otherwise at plan approval. |
| D7 | Deferred to Phase 02 planning. |
