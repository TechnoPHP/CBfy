# Phase 02 — Implementation Log

Running record of Phase 02 implementation, written as the work happens. Plan: [PHASE_02_PLAN.md](PHASE_02_PLAN.md). Decisions: [PHASE_02_PLANNING_LOG.md](PHASE_02_PLANNING_LOG.md).

## Dependencies added (purpose documented, as the user asked)

| Package | Version | Purpose | Where used |
|---|---|---|---|
| `jeremykendall/php-domain-parser` | ^6.4 (6.4.1) | Public Suffix List parsing, so `mystore.co.in` → websitename `mystore` (not `co`). Plain "drop the last label" is wrong for multi-part suffixes. Needs ext-intl (already enabled). | `src/Tenancy/TenantDatabaseNamer.php` |

## Deviations from the plan

| # | Plan said | Done instead | Why |
|---|---|---|---|
| D1 | `DEV_DB_ADMIN_USER/PASSWORD` (admin creds) for provisioning | Dedicated `ecom_provisioner` account (`TENANT_PROVISIONER_*`) with `CREATE USER` + rights on `tnt\_%` only | Least privilege: no root credentials in `.env`; still dev/test only |
| D2 | Registry interface has `credentialsFor()` | Records carry encrypted credentials; decryption happens lazily in `TenantConnectionManager` via a loader closure | Nothing is decrypted for requests that never touch the tenant DB |
| D3 | — | Core Table classes `TenantsTable`, `TenantDomainsTable`, `IdempotencyKeysTable` | Fallback Table classes are disabled; Cake fixtures need them |
| D4 | `GET /api/v1/tenant` → display_name, status, primary_host | Also returns `host` (the host that was resolved) | Lets the admin UI show which domain it is on; not sensitive |
| D5 | Plan §5: provisioning/error/suspended 503 | Same, plus a separate "being set up" page for `provisioning` | Friendlier message; same status code |

## Steps

### Step 0 — Approval (2026-12-03)
- Plan approved; dependencies approved with documented purposes; §12 defaults approved.
- Onboarding app changes moved into scope as step 12 (the app is `../onboardai-cake`, not a git repo → back up before every change).

### Step 1 — Config, cipher, value objects (2026-12-03)
- `config/app.php`: `Tenancy` block (platform hosts, base domain, credentials key, push keys, dev provisioner, approved timings) and `tenant_registry` cache (file engine, 10 min = stale window).
- `src/Tenancy/CredentialCipher.php`: sodium secretbox, `<keyId>:<base64>` format, `#[SensitiveParameter]` everywhere, `__debugInfo` hides keys, errors never contain plaintext/ciphertext.
- `TenantStatus` enum (only `active` is servable), `TenantContext` (no credentials), `TenantContextHolder` (refuses to overwrite a different tenant), `Registry/TenantRecord` (encrypted creds; `__debugInfo` redacts).
- `ErrorCode`: `TENANT_NOT_FOUND`, `TENANT_UNAVAILABLE`, `TENANT_SUSPENDED`, `INVALID_SIGNATURE`.
- Dependency `jeremykendall/php-domain-parser` installed (first 6.3.0 by accident: PowerShell/cmd stripped the `^`, pinning "6.3", which emits PHP 8.4 implicit-nullable deprecations; re-required from bash as `^6.4` → 6.4.1, clean); PSL snapshot saved to `resources/psl/public_suffix_list.dat` (16 980 lines, sha256 `37a35941…6657d`, fetched 2026-12-03).

### Step 2 — Core migrations (2026-12-03)
- `20261203100000_CreateTenants` (uuid, db_name unique; status indexed) and `20261203100100_CreateTenantDomains` (host globally unique, FK RESTRICT).
- Verified on dev core DB: migrate → rollback ×2 → migrate → status all `up`.

### Step 3 — Registry + host normaliser (2026-12-03)
- `Registry/TenantRegistryInterface` (`findByHost`, `findByUuid`), `DatabaseTenantRegistry` (core `default` connection, DB errors → `RegistryUnavailableException`), `CachedTenantRegistry` (60 s / 30 s negative / 10 min stale-if-error, `invalidate()`; cache values keep credentials encrypted).
- `HostNormalizer`: lowercase, strip port + trailing dot, IDN → punycode, rejects IPs, underscores, empty/over-long labels.
- Table classes `TenantsTable`, `TenantDomainsTable`, `IdempotencyKeysTable` (needed because fallback Table classes are disabled; Cake fixtures load a Table class to describe the schema).

### Step 4 — Namer (2026-12-03)
- `TenantDatabaseNamer`: PSL-based `tnt_<websitename>`, platform-subdomain rule, `_N` suffix on clash, ≤ 64 chars; `userNames()` → `<db>_app` / `<db>_mig` ≤ 32 chars (long names: 23 chars + 4-hex hash).
- Probe results: `www.mystore.com`→`mystore`, `mystore.co.in`→`mystore`, `mystore.github.io`→`mystore` (private PSL section honoured), `co.in` → rejected.

### Step 5 — Connections + worker scope (2026-12-03)
- `TenantConnectionManager` (static, like Cake's ConnectionManager): lazy `activate()` (no decrypt/no connect until used), `connection()` verifies `SELECT DATABASE()`, `release()` disconnects, drops the `tenant` config and clears the Table locator. Connection failures → 503 `TENANT_UNAVAILABLE`, logged with tenant uuid + error code only.
- `cacheMetadata => false` for the `tenant` connection: schema cache is keyed by connection NAME, which all tenants share.
- `TenantScope::run(uuid, fn)` for workers: registry → status policy → context + connection → always cleared; nesting refused.
- `TenantAwareTable` base class (connection always from the manager; throws without a tenant instead of falling back to core).

### Step 6 — Resolution, status policy, state pages (2026-12-03)
- `TenantResolutionMiddleware` replaces `HostHeaderMiddleware` (deleted). Reads only the raw `Host` header; platform hosts pass without tenant; unknown → 404; policy → 503/404; registry down → 503; `finally` clears context + connection.
- `TenantStatusPolicy` + exceptions `TenantStateException` → `TenantNotFoundException` (404), `TenantUnavailableException` (503, "setting up" or "unavailable" page), `TenantSuspendedException` (503), `TenantRequiredException` (404).
- `AppExceptionRenderer` renders tenant state pages (`templates/TenantState/*`, layout `tenant_state`: self-contained, noindex, dark-mode aware) and adds `Retry-After: 300` to tenant 503s (HTML and JSON).
- `skipLog` gains `TenantNotFoundException`, `TenantSuspendedException` (expected outcomes; random-host scans would flood the error log).
- Logs: every record carries `tenant_uuid` while a tenant is active; redaction keys + `credential`, `ciphertext`, `_enc`, `signature`.
- `/admin` requires a tenant (404 on the platform host); title uses the store name (escaped).
- Readiness adds `tenant_database` check on tenant hosts.

### Step 7 — Signed push API (2026-12-03)
- `RequestSignatureMiddleware`: HMAC-SHA256 over `METHOD\nPATH[?QUERY]\nTS\nNONCE\nsha256(body)`, ±300 s, key rotation via `REGISTRY_PUSH_KEYS`, nonce stored in `idempotency_keys` (scope `registry.push`) only after the signature verifies, opportunistic cleanup of expired nonces; identical 401 for every failure, reason logged.
- `PlatformHostOnlyMiddleware` (internal API is 404 on store hosts).
- `TenantRegistryWriter`: full validation, version ordering (`ignored_stale`), immutable `db_name` (409), host owned by another tenant (409), platform hosts refused, passwords encrypted, one transaction, cache invalidated for old + new hosts after commit.
- `PUT /api/internal/v1/tenants/{uuid}` (`Api/Internal/V1/TenantsController`), `GET /api/v1/tenant` (`Api/V1/TenantController`).

### Step 8 — Dev provisioning + commands (2026-12-03)
- `scripts/sql/phase02_create_tenant_provisioner.sql`: `ecom_provisioner` (dev/test only) = `CREATE USER` + `ALL ON tnt\_%.* WITH GRANT OPTION`. Run as root locally (credentials the user gave for DB setup; passwords passed via env, not printed).
- `DevTenantProvisioner`: refuses outside development/test; creates DB + `_app` (DML) + `_mig` (DDL); **escapes `_` in GRANT database names** (MySQL treats `_` as a wildcard there, so `tnt_a_b` would otherwise also match `tnt_aXb`).
- Commands: `bin/cake tenant provision-dev <host>`, `tenant migrate --tenant <uuid>|--all` (migrator account, temporary `tenant_migrator` connection), `tenant list` (no secrets).
- Local stores created: `alpha.shopify.local` → `tnt_alpha`, `beta.shopify.local` → `tnt_beta`. Verified: grants scoped to own DB, stored passwords `v1:` ciphertext, `tenant migrate --all` OK on both.
- `config/.env.example` documents all new variables; local `config/.env` got generated values (never printed; temporary backup deleted).

### Step 10 (part) — Backend tests (2026-12-03)
- New: `CredentialCipherTest`, `HostNormalizerTest`, `TenantDatabaseNamerTest`, `CachedTenantRegistryTest`, `TenantStatusPolicyTest`, `TenantRegistryWriterTest`, `TenantIsolationTest` (real `tnt_testalpha`/`tnt_testbeta`), `TenantHttpTest`, `Internal/V1/TenantsControllerTest`; updated `SpaControllerTest`, `ApplicationTest`.
- Test support: `tests/TestSuite/TestTenants` (provisions the two test DBs once per run, fresh passwords; skips locally without provisioner, **fails** in CI via `REQUIRE_TENANT_DB_TESTS=1`), `FakeTenantRegistry`, `CallbackHandler`, empty fixtures with explicit table names.
- `tests/bootstrap.php`: platform host `localhost`, base domain `test.local`, per-run push key, Array cache for the registry.
- Result: **172 tests, 580 assertions OK**; PHPCS 0 errors; PHPStan L8 no errors.
- Issues met: (1) fixtures failed only when run after app-booting tests → Cake fixtures need a Table class → added Table classes; (2) push tests 500 on the 2nd request → `configRequest()` merges recursively, so the body became an array of two bodies → reset `$this->_request` per push (test harness only); (3) once more, shell `printf`/`sed` mangled backslashes in PHP namespaces → fixed with the Edit tool (lesson from Phase 01 re-learned: never shell-edit backslash content).

### Step 9 — Frontend store card (2026-12-03)
- `frontend/src/modules/tenant/{api.ts, StoreCard.tsx}`: `GET /api/v1/tenant`; loading / store / "no store at this address" (404 `TENANT_NOT_FOUND` = empty state, not an error) / error + retry.
- `SystemStatusPage`: Store card above readiness; Refresh remounts the card (`key`), which also satisfies oxlint `set-state-in-effect`; readiness rows labelled "Platform database" / "Store database".
- Tests: `StoreCard.test.tsx` (3), `SystemStatusPage.test.tsx` updated (per-URL fetch mocks); helper `src/test/mockApi.ts` (`apiRoutes`, `respond`; intentionally does not import vitest).
- Result: oxlint clean, `tsc -b` clean, **12 tests** pass, build OK.
- Local quirk: under Git Bash on this machine, vitest intermittently failed every suite with "Vitest failed to find the current suite" (at `src/test/setup.ts`). The same tree passes consistently from PowerShell (both `d:` and `D:` paths); clearing `node_modules/.vite*`/`.vitest-cache` and `--no-fsModuleCache` did not change the Bash result. Not a code problem; CI (Linux) is the reference. Run frontend tests from PowerShell or the VS Code terminal locally.

### Step 10 — CI + remaining tests (2026-12-03)
- `.github/workflows/ci.yml` backend job: tenancy env (`TENANT_DB_USER_HOST='%'`, `REQUIRE_TENANT_DB_TESTS=1`), "Create tenant provisioner account" step (same SQL script, `localhost`→`%`), "Tenant commands smoke test" (`provision-dev ci.test.local` → `migrate --all` → `list`, asserts `tnt_ci` listed and no `v1:` ciphertext printed). Secrets check still clean.
- `TenantRegistrySchemaTest` (constraints, host unique across tenants, db_name unique, FK RESTRICT).
- Table associations `Tenants hasMany TenantDomains` / `TenantDomains belongsTo Tenants` (DATABASE_RELATIONSHIPS rule: FK + association).
- Live check via `bin/cake server` + `Host` headers: alpha/beta → own store; platform `/api/v1/tenant` → 404; unknown → 404; ready on alpha → `database` + `tenant_database` ok; `/admin` 200 on alpha, 404 on platform/unknown; spoofed `X-Forwarded-Host`/`X-Tenant-Id`/`?tenant=` → still alpha; `Host: evil_host` → 400.
- Apache: `ServerAlias *.shopify.local` added to `deploy/apache/shopify.local.conf` and the installed `httpd-vhosts.conf` (backup `httpd-vhosts.conf.bak-2026-12-03-phase02`); `httpd -t` Syntax OK. **Restart needs admin (user step)**, plus hosts entries for alpha/beta.
- Backend totals: **176 tests, 588 assertions OK**; PHPCS clean; PHPStan L8 clean.

### Step 11 — Documentation (2026-12-03)
- New: `docs/REGISTRY_CONTRACT.md` (naming, accounts/grants, push API, signing, payload, responses/retries, statuses, keys, Onboarding checklist), `docs/DEPENDENCIES.md` (purpose of every runtime dependency + PSL refresh procedure).
- Rewritten: `docs/TENANT_ARCHITECTURE.md` (implemented design, flow diagram, components, policy, outage table, R1–R6 resolved, known limits).
- Updated: `ARCHITECTURE.md`, `DATABASE_DESIGN.md` (tnt_* DBs, accounts, `tenants`/`tenant_domains`), `DATABASE_RELATIONSHIPS.md` (ER diagram), `API_STANDARDS.md` (codes + Phase 02 endpoints), `SECURITY.md`, `DEPLOYMENT.md` (local tenancy setup, production env, Redis note, per-tenant backup), `TESTING_STRATEGY.md`, `README.md`.

### Step 12 — Onboarding app: inspection (2026-12-03, read-only so far)
- `../onboardai-cake` is a CakePHP port of a Laravel app with its own docs/phases (`docs/20-build-progress.md`). Not a git repository.
- Provisioning chain: `TenantService::register` → CDN → `TenantDatabaseService::provision` (`<slug>_db`, one `<slug>_user` with `GRANT ALL`, `utf8mb4_unicode_ci`) → schema via `TenantDBCloneService` (template clone script **or** external `tenant_service_url/admin/tenant/setup`) → DNS.
- Status lives in two places: `master.tenants.status` ('0'–'8'; `TenantService::updateStatus` writes '1'/'0' from `stores.status`) and `stores.status` / `db_status` / `deploy_status` (`pending`, `provisioning`, `active`, `suspended`, `failed`, `error`, …). `TenantStoreImportService::STATUS_MAP` maps 5/6 → suspended.
- `cakephp/queue` is installed (`src/Job/*`).
- **Paused for user decisions** (scope, status source, push delivery, git init) before changing any Onboarding file.

#### User decisions for step 12 (2026-12-03)
| ID | Question | Decision |
|---|---|---|
| P2-D5 | Onboarding scope | **Naming + accounts + push**: `tnt_` naming (same rule), `_app`/`_mig` accounts instead of `GRANT ALL`, signed push after every tenant change. Template-clone / tenant-setup paths stay (use `_mig`). |
| P2-D6 | Status source | **Derive from Store**: `status=active` ∧ `db_status=active` → active; `suspended` → suspended; canceled/deleted → terminated; db/deploy `failed`/`error` → error; else provisioning. |
| P2-D7 | Delivery | **Queue job + resync**: cakephp/queue job with retries/backoff + `bin/cake registry resync`. |
| P2-D8 | Git | **git init + baseline commit** in `onboardai-cake` (local only, no remote) before any change. |

### Step 12 — Onboarding app implemented (2026-12-03)
- `onboardai-cake` put under **local git** (no remote): baseline commit `4621897` = the app exactly as found. All Phase 02 changes there are uncommitted diffs on top (review with `git -C ../onboardai-cake diff` / `status`).
- Changes (details in `onboardai-cake/docs/20-build-progress.md`, 2026-12-03 entry, and `docs/08-services-tenant-provisioning.md`):
  - `src/Service/Registry/TenantDatabaseNamer.php` (same rule + same test vectors as ecommerce), PSL dependency + identical snapshot.
  - `TenantDatabaseService`: `tnt_` names, `<db>_app` (DML) + `<db>_mig` (DDL) instead of `GRANT ALL`, escaped `_` in GRANT, `utf8mb4_0900_ai_ci`, deprovision drops both accounts; `tenants.db.username/password` = migration account (clone/setup need DDL) + new `app_*`/`migrator_*` keys.
  - Push: `RegistrySyncBehavior` (Stores, StoreDomains, Tenants) → `registry_sync_states` outbox (new migration) + `PushTenantRegistryJob` (queue) → `RegistrySyncService` → `RegistryPayloadBuilder` (status per P2-D6) → `EcommerceRegistryClient` (HMAC). Retries/backoff via `bin/cake registry resync --due` (cron; the fs queue transport cannot delay messages). Config `Ecommerce.registry.{url,keyId,secret}` (empty = off).
- Verification:
  - 30 new Onboarding unit tests pass (incl. a signing vector computed by the ecommerce verifier). The 5 failing `PagesControllerTest` tests fail identically on the baseline commit (pre-existing).
  - PHPStan L8 on new files clean; `TenantDatabaseService` has the same 10 pre-existing findings as baseline. PHPCS: new files have only long-line warnings (Onboarding's existing files have 12 errors baseline).
  - Onboarding migration migrate → rollback → migrate on `enroll_cake`.
  - **Cross-app E2E** (scratch script, not committed): Onboarding's `TenantDatabaseService` created `tnt_gamma` + `tnt_gamma_app`/`tnt_gamma_mig` (grants scoped to `tnt\_gamma`) → signed push to `http://shopify.local` (Apache) → `applied`; wrong secret → `401 INVALID_SIGNATURE`; ecommerce `tenant list` shows Gamma; `Host: gamma.shopify.local` → Gamma store, readiness `tenant_database` ok; `tenant migrate` ran with `tnt_gamma_mig`.
- Findings reported to the user, not changed: `TenantService::buildDb()` writes the Onboarding app's **own** `default` DB credentials into `tenants.db` as a placeholder (never pushed by the new code); `composer audit` in Onboarding lists 12 advisories in `twig/twig`, `twig/markdown-extra`, `symfony/config`, `symfony/filesystem` (pre-existing).
- Dev stores now: `alpha.shopify.local` (tnt_alpha), `beta.shopify.local` (tnt_beta) via `tenant provision-dev`; `gamma.shopify.local` (tnt_gamma) via the Onboarding code path.

### Commit (2026-12-03)
- Pre-commit secrets check (now scanning the staged files) flagged `'password' => '[REDACTED]'` in `TenantDbCredentials::__debugInfo()` — a false positive, but CI would fail on it; replaced the literal with a class constant. Re-verified: secrets check clean, 176 tests OK, PHPStan/PHPCS clean.

### Apache verification after user restart + hosts entries (2026-12-03)
- `http://{alpha,beta,gamma}.shopify.local/api/v1/tenant` → own store each; `/admin/system` → 200 on all three.
- `http://shopify.local/api/v1/health/ready` → 200; `http://shopify.local/admin` → 404 (platform host has no store).
- `http://alpha.shopify.local/api/v1/health/ready` → `database` + `tenant_database` ok.
- `enrollnow.local` → 200 (unaffected). Unknown hosts like `nobody.shopify.local` can't be tested via Apache without a hosts entry (no wildcard DNS on Windows); covered by tests and the dev-server check.

### Step 13 — Real store through Onboarding: preparation (2026-12-03)
- User found no stores in the Onboarding admin: correct, alpha/beta were created by the ecommerce dev command and gamma by a scratch E2E script; nothing was saved in Onboarding's `stores`/`tenants`. User chose option 1: create a real store through Onboarding.
- Blockers found and user decisions (P2-D9…D11):
  | ID | Blocker | Decision |
  |---|---|---|
  | P2-D9 | `app.base_domain` = example.com | set `shopify.local` (system setting in `enroll_cake`; previous value `example.com`) |
  | P2-D10 | after DB creation Onboarding POSTs owner name/email/password hash to the external tenant-setup service `api.b3c2.com` | **never use it**; build a local replacement |
  | P2-D11 | S3 not configured → CDN step fails → DB step never runs | user will provide S3 credentials |
- Local replacement (P2-D10): the ecommerce app is now the tenant-setup service.
  - Ecommerce: `src/Tenancy/TenantMigrator.php` (logic moved out of `TenantMigrateCommand`), signed `POST /api/internal/v1/tenants/{uuid}/setup` (`TenantsController::setup`, platform host only, 404 if not pushed yet, runs tenant migrations with `_mig`, idempotent). Tests: setup creates the migrations table in `tnt_testalpha` via the migration account and is idempotent; unknown tenant 404; unsigned 401; store host 404. **179 tests, 595 assertions OK**; PHPCS/PHPStan clean.
  - Onboarding: `TenantDBCloneService::migrate()` → `setupViaEcommerce()` when `Ecommerce.registry` is configured (sync push → setup → completion); `syncUserCredentials()` is a no-op in that mode (no call to the external service at all); completion steps extracted from `Api\TenantMigrateController::callback()` into `TenantMigrationCompletionService` (callback uses it too); `EcommerceRegistryClient::setup()`. 30 Onboarding registry tests still pass; PHPStan: no new findings beyond the controller's pre-existing ones.
  - Config: Onboarding `config/app_local.php` (git-ignored) got `Ecommerce.registry` (`url` http://shopify.local, key id/secret = ecommerce `REGISTRY_PUSH_KEYS`; backup kept in the session scratchpad, not in the repo).
- Docs: `REGISTRY_CONTRACT.md` §11, `API_STANDARDS.md` endpoint row.
- **Waiting for the user**: S3 credentials in the Onboarding admin settings, then the store-creation run.

### Step 14 — First real store via Onboarding: `delta` (2026-12-03)
- User created `delta` through the admin "create for client" flow (URL only; no UI button) after entering S3 credentials.
- Result: Onboarding `stores`: cdn/db/deploy all `active`, progress 100, **`status` still `provisioning`**; `tenants.db.database` = `tnt_delta`, accounts `tnt_delta_app`/`tnt_delta_mig`; ecommerce `tenant list` shows delta (`tnt_delta`, `delta.shopify.local`, status provisioning) — push + setup worked. `registry_sync_states` row `pending` (queued push, no worker running).
- Gap found (pre-existing in Onboarding): no code sets `stores.status = active` when provisioning finishes, so per P2-D6 ecommerce shows "being set up". Decision requested from the user.
- Onboarding UI fix on the store page (card padding), see `onboardai-cake/docs/20-build-progress.md`.
- **P2-D12 (user): stores activate automatically** when all provisioning steps succeed (`TenantMigrationCompletionService::activateIfProvisioned()` in Onboarding, immediate push). Delta activated: Onboarding `active`, sync `synced` 200, ecommerce `tenant list` active; `Host: delta.shopify.local` → store API active, readiness `tenant_database` ok, `/admin/system` 200. Hosts entry for delta must be added manually (Onboarding's debug DNS step can't write the hosts file). Onboarding tests: 33 pass.

### Approval (2026-12-03)
- User added the `delta.shopify.local` hosts entry and approved Phase 02 ("did both"). Verified through Apache: `http://delta.shopify.local/api/v1/tenant` → delta active; `/admin/system` → 200.
- Ecommerce `main` is 3 commits ahead of `origin`. CI (provisioner step, required tenant DB tests, command smoke test) runs once the user pushes.
