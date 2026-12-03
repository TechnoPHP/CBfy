# Phase 01 — Implementation Log

Running record, appended after each step. Plan: `PHASE_01_PLAN.md`. Inspection: `PHASE_01_INSPECTION_LOG.md`.

## 2026-12-02 — Approval and start
- User approved the plan ("check and start"). D1/D5/D8 accepted as recommended.
- Checked before starting:
  - git initialised by user (was `master`, no commits). Renamed to `main` (D1).
  - `extension=sodium` enabled by user, verified loaded (D8).
  - Core DBs/users: **not yet created** (SQL script hadn't been provided yet; now provided, see step 3).
  - Apache vhost / hosts entry for `shopify.local`: not present yet.

## Step 1 — Housekeeping
- Moved `docs/phases/` → `docs/claude-spec/phases/` to match README paths (D5).

## Step 2 — CakePHP scaffold
- `composer create-project cakephp/app:5.*` in scratch dir, copied in. Result: **CakePHP 5.4.5**, cakephp/migrations ^5, PHPUnit ^11.5.3||^12.1.3||^13 (13.4.8 installed), PHPStan config level 8, PHPCS CakePHP ruleset, GitHub Actions `ci.yml`.
- `bin/cake version` → 5.4.5.

## Step 3 — Database setup script (user to run)
- Added `scripts/sql/phase01_create_core_databases.sql`:
  - DBs `ecommerce_core_dev`, `ecommerce_core_test` (utf8mb4 / utf8mb4_0900_ai_ci).
  - `ecom_app@localhost`: SELECT/INSERT/UPDATE/DELETE on dev only (runtime).
  - `ecom_migrator@localhost`: DDL + DML on dev and test (migrations, fixtures). No GRANT OPTION, no global privileges.
  - Passwords supplied as session variables at run time, so they aren't stored in the file.
- **Pending: user runs it and fills passwords into `config/.env`.**

## Step 4 — Environment configuration and secrets
- `config/.env.example` rewritten for this app (APP_ENV, DB_*, DB_MIGRATOR_*, DB_TEST_*, LOG_DRIVER).
- `config/.env` created locally (git-ignored, verified with `git check-ignore`); salt moved from generated `app_local.php` into it. Passwords blank until the user fills them.
- `config/app.php` Datasources: `default` (runtime), `migrator` (schema), `test` — all values from env, 3 s connect timeout. No tenant connection (Phase 02).
- `config/app_local(.example).php` emptied of credentials; overrides only.
- `config/bootstrap.php`: `.env` loaded only if file exists **and** dev-only `josegonzalez/dotenv` is installed, so production can't read `.env`.
- `src/Core/EnvironmentGuard.php`: boot refuses outside development/test if DEBUG on, salt < 32 chars/placeholder, or APP_FULL_BASE_URL not https. Unknown APP_ENV = production. Salt marked `#[SensitiveParameter]`, verified redacted in the stack trace.
- Verified: dev boots (`bin/cake version` → 5.4.5); production with bad config fails with a clear message.

## Step 5 — API conventions, errors, request ids, logging
- `src/Middleware/RequestIdMiddleware.php`: outermost middleware. Reuses an incoming `X-Request-Id` only if it matches `[A-Za-z0-9._-]{8,64}`, else generates 32-hex. Sets request attribute, `RequestContext` (for logs, cleared in `finally`) and the response header.
- `src/Error/ErrorCode.php` (stable code catalogue), `ApiException.php` (code + client-safe details, `validation()` factory), `ApiErrorMapper.php` (Throwable → status/code/message; 5xx always generic; internal 4xx messages such as MissingRoute replaced by generic text; `debug` block only when DEBUG on).
- `src/Error/AppExceptionRenderer.php`: JSON error envelope for `/api/*`; Cake HTML pages elsewhere. Registered via `Error.exceptionRenderer`.
- `src/Http/ApiResponse.php`: success/error envelope builders, `Cache-Control: no-store`, `nosniff`.
- `src/Log/Formatter/RedactingJsonFormatter.php`: JSON lines `{ts(ms), level, message, request_id, channel, context}`; redacts context keys containing password/secret/token/authorization/cookie/api_key/private_key/salt/card_number/cvv/cvc/ssn at any depth; throwables reduced to class/message/code. (Cake's own JsonFormatter drops context, so it couldn't be reused.) `LOG_DRIVER=stdout` switches to ConsoleLog for GCP.
  - Smoke-tested: `{"password":"[REDACTED]","user":{"api_token":"[REDACTED]","id":5}}`.
- `config/routes.php`: `/api/v1/*` prefix routes; **`fallbacks()` removed** (auto-exposes every controller/action); CSRF moved from global to the web scope (secure cookie outside dev/test, SameSite=Lax). `/admin` + `/admin/*` → React SPA shell.
- `src/Application.php`: middleware order RequestId → ErrorHandler → HostHeader → Asset → BodyParser → Routing; `HealthCheckService` registered in the DI container.

## Step 6 — Health endpoints
- `src/Service/Health/{HealthCheckInterface, HealthCheckResult, DatabaseHealthCheck, HealthCheckService}.php`; `src/Controller/Api/V1/{ApiController, HealthController}.php`.
- Manual smoke test (`bin/cake server`, DB not configured yet):
  - `GET /api/v1/health/live` → 200 `{"data":{"status":"ok"},"meta":{"request_id":"…"}}`
  - `GET /api/v1/health/ready` → 503 `SERVICE_UNAVAILABLE`, `checks:[{"name":"database","status":"fail"}]` (expected without DB), echoes `X-Request-Id: test-req-12345`.
  - `GET /api/v1/nope` → 404 `NOT_FOUND` JSON.
  - `POST /api/v1/health/live` → 404 at first; changed routes so the action's `allowMethod` gives **405 + `Allow: GET, HEAD`**. Re-verified.
  - `X-Request-Id: <script>` → replaced with a generated id.
- **Phase 02 note:** skeleton `HostHeaderMiddleware` allows only the `APP_FULL_BASE_URL` host in production. That's correct now, but it must be replaced by a tenant-registry-validated host check when custom domains/subdomains are resolved (Phase 02).

## Step 7 — Migrations
- `config/Migrations/20261202120000_CreateIdempotencyKeys.php` (D4). Core DB, **platform-level only**: `id` bigint unsigned PK; `scope` varchar(64); `idempotency_key` varchar(255); `request_hash` char(64); `status` varchar(16) default `processing`; `response_status`; `response_body` JSON; `locked_until`; `expires_at`; `created`/`modified`. Unique `(scope, idempotency_key)`; index `expires_at`. Reversible via `change()`.
- `config/Migrations/Tenant/README.md`: tenant migration set convention, empty until Phase 02. Verified that `cakephp/migrations` 5.2.6 discovery is non-recursive (`<dir>/*.php`), so the two sets can't mix.
- Composer scripts: `migrate`, `migrate:status`, `migrate:rollback` (all `--connection migrator`).
- **Run/rollback not executed yet: waiting for the DB setup.**

## Step 8 — Static analysis / coding standard
- Added `phpstan/phpstan` ^2.1 (dev). Removed unused `psalm.xml`. Composer metadata renamed (`local/ecommerce-app`, proprietary). Scripts: `stan`, `check` = cs-check + stan + test.
- PHPCS (CakePHP standard): initially 25 errors/6 warnings, mostly missing docblocks. Fixed (docblocks generated from signatures, then key ones reworded by hand; long lines wrapped). **Now clean** on `src`, `tests`, `config/Migrations`.
- PHPStan level 8: **No errors** (needed a `@extends Helper<View>` generic on ViteHelper).

## Step 9 — PHP tests written (not yet run: need test DB)
- Unit: `Core/EnvironmentGuardTest`, `Middleware/RequestIdMiddlewareTest` (incl. log-forging ids, context cleared on exception), `Error/ApiErrorMapperTest` (no internal message/DB user leakage), `Log/Formatter/RedactingJsonFormatterTest`, `Service/Health/HealthCheckServiceTest`, `View/Helper/ViteHelperTest`.
- Integration/API: `Service/Health/DatabaseHealthCheckTest` (real test DB + bad credentials), `Controller/Api/V1/HealthControllerTest` (envelope, request id, ready 200/503 via container mock, no connection details leaked, JSON 404, 405 + Allow, API not CSRF-protected, debug block on/off), `Controller/SpaControllerTest`, `Migrations/IdempotencyKeysSchemaTest` (columns, indexes, unique constraint enforced).
- `ApplicationTest` updated for the new middleware order. Restored the skeleton's explicit `/pages/*` route so the existing `PagesControllerTest` (including its CSRF tests on the web scope) keeps working.

## Step 10 — Frontend
- `npm create vite@latest` (react-ts): **React 19.3, TypeScript 7.0 (strict + noUncheckedIndexedAccess), Vite 8.4, oxlint** (current template linter, kept instead of ESLint). Added Bootstrap 5.3.9 + Sass, react-router 7, Vitest 5, Testing Library, jsdom. `npm audit --omit=dev`: 0 vulnerabilities.
- npm 11 held `@parcel/watcher`'s install script (native watcher, pulled in by Sass). **Left unapproved**: the Vite build doesn't need it; build verified without it.
- Structure: `src/app/` (router, layout), `src/shared/api/client.ts` (envelope parsing, ApiError, NETWORK_ERROR/INVALID_RESPONSE), `src/shared/ui/StateViews.tsx` (Loading/Error/Empty), `src/modules/system/` (readiness API + System Status page; 503 with report = "degraded", not an error).
- Build → `webroot/build/` with `manifest.json` (git-ignored; CI/deploy builds it). Dev: Vite dev server with `/api` proxy, used by Cake when `VITE_DEV_SERVER_URL` set and debug on.
- Results: `npm run typecheck` OK, `npm run lint` OK (warnings denied), `npm test` **9/9 passed**, `npm run build` OK (JS 100 kB gzip, CSS 31 kB gzip).
- Cake side: `src/View/Helper/ViteHelper.php`, `src/Controller/SpaController.php` (X-Frame-Options DENY, nosniff, Referrer-Policy), `templates/layout/spa.php` (noindex), `templates/Spa/admin.php`. Smoke test: `/admin/system` 200 with hashed assets; asset 200.

## Step 11 — CI, secrets check, ops files
- `.github/workflows/ci.yml` rewritten: jobs `secrets`, `php-quality` (PHPCS + PHPStan), `frontend` (lint/typecheck/test/build, uploads build), `backend` (MySQL 8.4 service; same SQL setup script with `%` hosts; migrate → rollback → migrate; asserts runtime user can't run DDL; PHPUnit). Removed skeleton `stale.yml`, `ISSUE_TEMPLATE.md`; added npm to dependabot; new PR template with phase checklist.
- `scripts/ci/check-no-secrets.sh`. **First version missed a planted lowercase `"password" => "…"`** (case-sensitive match). Fixed with `-i`; re-verified it catches the plant and passes the real tree; added filenames to output.
- `deploy/apache/shopify.local.conf` prepared (not installed).

## Step 12 — Documentation
- Wrote ARCHITECTURE, TENANT_ARCHITECTURE (incl. onboarding findings + R1–R6), DATABASE_DESIGN, DATABASE_RELATIONSHIPS, API_STANDARDS, SECURITY, DEPLOYMENT, TESTING_STRATEGY, ADR 0001, PHASE_TRACKER, README.

## Step 13 — Database setup (user provided root credentials mid-session)
- User supplied MySQL `localhost` / `root` / `root`. Used **only** to run `scripts/sql/phase01_create_core_databases.sql` once (root password passed via `MYSQL_PWD`, not on the command line). Generated two random 32-hex passwords for `ecom_app` / `ecom_migrator` and wrote them straight into git-ignored `config/.env`; never printed.
- Grants verified exactly as designed (`SHOW GRANTS`).
- **Recommendation for the user:** change the MySQL root password from `root`; the app never needs it.

## Step 14 — Migrations and tests against the real DB
- `composer migrate` ✔ → `migrate:rollback` ✔ (status down) → `migrate` ✔ (status up). Schema checked with `SHOW CREATE TABLE`.
- `ecom_app` `CREATE TABLE` → `ERROR 1142 … CREATE command denied` ✔; `SELECT` works ✔.
- PHPUnit: **OK (58 tests, 186 assertions)** on first run.
- Restarted dev server (old process had loaded env before passwords existed). `/api/v1/health/ready` → **200**, database ok (4 ms). `/admin/system` → 200.
- Found: expected 4xx (405/404) were logged at `error` level with full stack traces. Added `Error.skipLog` for NotFound/MethodNotAllowed/MissingController/MissingRoute. Verified error.log stays empty for those; tests still 58/58; PHPStan clean.

## Step 15 — Final verification (all green)
`composer check` (PHPCS clean, PHPStan no errors, PHPUnit 58/186 OK) · oxlint OK · tsc OK · Vitest 9/9 · build OK · secrets check OK · 192 files staged-able, no `.env`/`app_local.php`/build/node_modules tracked.
Completion report: `PHASE_01_RECORD.md`. Tracker: Phase 01 = **Awaiting review**. **Nothing committed** (awaiting user instruction). **Phase 02 not started.**

## Step 16 — Initial commit (user request)
- Remote `origin` = `https://github.com/TechnoPHP/CBfy.git` (set by user); `git ls-remote` showed it empty.
- Staged 193 files; secrets check passed on the staged set; no `.env`, `app_local.php`, `webroot/build`, `node_modules`, `logs/`, `tmp/` staged; `.env.example` holds only placeholders.
- Commit `a5f8ac6` on `main`: "Phase 01: ecommerce foundation and repository architecture". **Not pushed** (waiting for user confirmation).

## Step 17 — Apache vhost `shopify.local` installed (user request)
- Apache services (`Apache2.4`, `Apache_php7`, `Apache_php8`) were all stopped, so no other site was interrupted. `Apache_php8` service args: `-D php8`.
- Backed up `conf/extra/httpd-vhosts.conf` → `httpd-vhosts.conf.bak-2026-12-02-shopify`, appended `deploy/apache/shopify.local.conf`.
- `httpd -t -D php8` → Syntax OK (pre-existing `NameVirtualHost` deprecation warning, unrelated). `httpd -S` lists `namevhost shopify.local`.
- Session not elevated, so the user ran the admin steps: hosts entry `127.0.0.1 shopify.local`, `Start-Service Apache_php8` (now Running).
- Verified via Apache: `/api/v1/health/live` 200; `/api/v1/health/ready` 200 (database ok); `/admin/system` 200 with built assets; asset 200.
- Exposure check: `/.env`, `/config/.env`, `/vendor/autoload.php`, `/logs/error.log`, `/composer.json` → 404; `/../config/.env` and encoded traversal → 400; no `.env` content returned.
- Other vhosts after start: `enrollnow.local` 200, `localhost` 200, `ecom.local` 301 (that app's own redirect; not changed by this work).

## Step 18 — First CI run on GitHub (run 46890447630, commit 2031b86)
- User pushed `main` to `origin` (TechnoPHP/CBfy); `origin/main` = `2031b86`.
- Results: Secrets check ✔ · PHP coding standard & static analysis ✔ · Frontend lint/typecheck/tests/build ✔ · **Backend tests ✘**: failed at "Migrations - migrate, rollback, migrate" with exit code 126. DB creation step before it passed; PHPUnit didn't run.
- Cause: `bin/cake` was committed as mode 100644. Git on Windows has `core.filemode=false`, so the skeleton's executable bit was lost; Linux runners can't execute `bin/cake` (used by `composer migrate`). Not visible locally because Windows ignores the bit.
- Fix: `git update-index --chmod=+x bin/cake scripts/ci/check-no-secrets.sh` → 100755.
- Also reported: GitHub warns that actions/checkout@v4, actions/cache, actions/download-artifact@v4 target the deprecated Node 20 runtime. Left for Dependabot's github-actions update (enabled) rather than guessing version tags.

## Step 19 — CI green on GitHub (run 46891117431, commit acc8f77)
- All jobs passed: Secrets check · PHP coding standard & PHPStan · Frontend lint/typecheck/tests/build · Backend (MySQL 8.4: DB + least-privilege users created, migrate → rollback → migrate, runtime user DDL denied, PHPUnit).
- Phase 01 acceptance criteria now verified locally **and** in CI.
- Dependabot PR `dependabot/npm_and_yarn/frontend/react-router-8.5.3` (run 46890639831, commit 7eb0239): backend job failed at migrations with the same exit-126 cause, because the branch predates the executable-bit fix. Its frontend job passed on react-router 8. Needs a rebase onto `main` (comment `@dependabot rebase` on the PR) before review; it's a major version bump, so it needs review, not auto-merge.

## Step 20 — Phase 01 approved
- User approved Phase 01 on 2026-12-02. Tracker and record set to **Complete**.
- Phase 02 not started; waiting for the user to approve moving to Phase 02 planning.
