# Phase 04 — Implementation Log

Running record of Phase 04 implementation, written as the work happens. Plan: [PHASE_04_PLAN.md](PHASE_04_PLAN.md). Decisions: [PHASE_04_PLANNING_LOG.md](PHASE_04_PLANNING_LOG.md).

## Dependencies added (purpose documented, as the user asked)

| Package | Version | Purpose | Where used |
|---|---|---|---|
| `aws/aws-sdk-php` | ^3.0 (3.411.1) | Official AWS SDK: server-side media storage restricted to the store's folder and the S3 connection test; product images (Phase 07) build on it. Its `MockHandler` lets tests run without network. Pulled in `guzzlehttp/guzzle` 8, `guzzlehttp/psr7`, `guzzlehttp/promises`, `mtdowling/jmespath.php`, `aws/aws-crt-php`; `composer audit`: no advisories. | `src/Storage/TenantStorage.php`, `src/Settings/Integration/StorageTester.php` |

## Deviations from the plan

| # | Plan said | Done instead | Why |
|---|---|---|---|
| D1 | Brief: `/api/v1/store/...` | `/api/v1/admin/...` (already in the plan as a deviation from the brief) | Existing staff-session scope with CSRF and the route-permission test |
| D2 | Brief: `integration_configuration_audit_logs` | Existing `audit_events` (already in the plan) | One audit trail per store |
| D3 | Currency list from ICU | Fixed list of the 156 active ISO 4217 codes, names from ICU | ICU also lists historical currencies (DEM, FRF, …) and exposes no "still in use" data |
| D4 | Google Maps / Analytics "test" | No test button; values are format-checked on save (`POST …/test` answers 409) | A test would call Google with the key; the plan said "format check only" |
| D5 | — | A store's SMTP test that passed but whose real send later fails marks the integration `error` and stops using it until re-tested | P4-D5 "no silent fallback" made concrete |

## Steps

### Step 0 — Approval (2026-12-03)
- User: "approved" (plan incl. `aws/aws-sdk-php` and the §9 defaults).

### Step 1 — Dependency, config, permissions (2026-12-03)
- `composer require aws/aws-sdk-php:^3.0` (3.411.1), no advisories.
- `config/app.php`:
  - `StoreSettings` (`TENANT_SETTINGS_KEY`, `TENANT_SETTINGS_KEY_ID`)
  - `Storage.s3` (`STORAGE_S3_BUCKET`, `STORAGE_S3_REGION`, `STORAGE_CDN_URL`, `AWS_ACCESS_KEY_ID` / `AWS_SECRET_ACCESS_KEY` from the server environment)
  - `Auth.limits.integration_test` = 5 per 10 min

  `config/.env.example` documents them. The local `config/.env` got a freshly generated `TENANT_SETTINGS_KEY` (not printed, not committed).
- `Permission`: `settings.view`, `settings.manage`, `integrations.view`, `integrations.manage`, with labels and groups. They are **not reserved** (P4-D4): they appear in the role editor; Super Admin gets them through `RoleCatalog::sync()`.

### Step 2 — Tenant schema, settings, addresses (2026-12-03)
- Migrations `20261203230000_CreateSiteSettings`, `…230100_CreateBusinessAddresses`, `…230200_CreateIntegrationConfigurations`; table classes. Applied to alpha, beta, gamma and delta.
- `Settings/SettingsCatalog` (groups general / regional / storefront, defaults en_IN / Asia/Kolkata / INR, option lists from intl), `SettingsService` (validated partial updates, unknown keys refused, audit `settings.updated` with from/to), `AddressService` (exactly one primary, audit).

### Step 3 — Secrets, integrations, testers (2026-12-03)
- `Settings/Secret/SecretStore` interface + `EncryptedSecretStore`: XChaCha20-Poly1305 AEAD, key from `TENANT_SETTINGS_KEY`, associated data = store uuid + integration code, `v1:` key id, `__debugInfo` redacts.
- `Settings/Integration/IntegrationCatalog`: storage, smtp, google_maps, google_analytics. It defines fields, secrets, defaults, validation, `missing()` and `upcoming()`, and has a `register()` hook for later phases.
- `Settings/Integration/IntegrationService`:
  - safe `get` / `list` (secrets only as `{configured}`)
  - `save`: write-only secrets; empty means keep; enabling requires a complete configuration; a changed configuration clears the last test
  - `removeCredential`
  - `test`: rate-limited; result stored with a safe message
  - `activeSmtp` / `markSendFailure`
  - audit events: `integration.updated`, `integration.secret_replaced`, `integration.secret_removed`, `integration.tested`
- `SmtpTester` (connect + TLS + auth, optional test email, safe messages) and `StorageTester` (write / read / delete a test object under `<uuid>/system/`).
- Bug caught by PHPStan before running: the website URL check used `#` as both the regex delimiter and a character in the pattern; switched to `~`.

### Step 4 — Storage and store email (2026-12-03)
- `Storage/TenantStorage`: platform bucket from server config; every key `<store uuid>/<path>`; relative paths validated (no `..`, `.`, empty, absolute, backslash or control characters); CDN or presigned URLs.
- `AuthNotifier` (P4-D5):
  - When the store's SMTP is enabled **and** its last test passed, all store emails use it, from the store's address and reply-to.
  - A failure while sending through it, or an unreadable stored password, marks the integration `error`. Nothing is sent from the platform address instead.
  - If the store's SMTP can't be looked up (e.g. the store isn't migrated yet), the platform default is used.

### Step 5 — APIs (2026-12-03)
- `Api/V1/Admin/{Dashboard,Settings,Addresses,Integrations}Controller`, with routes under `/api/v1/admin` and `_permission` on every route.
- `DashboardService`: store summary plus a setup checklist filtered by the admin's permissions.
- `GET /api/v1/tenant` gains `storefront: {status, maintenance_message}` (public; the message is shown only in maintenance).
- DI registrations for `SecretStore`, testers and services. `AuthNotifier` gets `IntegrationService`.

### Tests (2026-12-03)
- **Unit tests**:
  - `Settings/EncryptedSecretStoreTest`: seal/open, bound to the store and the integration, wrong key, tampering, no key, dumps.
  - `Settings/TenantStorageTest`: AWS `MockHandler`; all keys inside `<uuid>/`; nine escaping paths refused; CDN and signed URLs.
  - `Settings/CatalogsTest`: defaults, options, validation, write-only secrets, extensibility, SMTP config and messages.
- **HTTP tests** on the real test stores:
  - `SettingsApiTest` (7): defaults, validation, audit, history, storefront status, addresses, permissions, dashboard, isolation.
  - `IntegrationsApiTest` (12):
    - secrets are write-only and appear in no response, audit row or log (plain value or ciphertext)
    - the server-side tester receives the decrypted value
    - tests are rate-limited (429 + `Retry-After: 600`)
    - enabling needs a complete configuration
    - removing the credential works
    - a sealed secret copied to beta can't be opened (503; no tester call)
    - the storage bucket and folder are read-only; a client-sent bucket/folder is refused
    - the storage test fails safely when the server has no bucket
    - Maps and Analytics are public IDs
    - permissions are enforced
    - store email goes through the store's SMTP only when it is enabled and tested, with no fallback on failure
- **Updated tests**:
  - `TenantHttpTest`: the store response now includes the storefront status.
  - `TenantAuthSchemaTest`: the three new tables are rolled back and re-created; the Super Admin permission count comes from the catalog.
  - `AuthTestCase`: gains `put`; test stores also clear the new tables.
- Pitfalls:
  - MySQL JSON columns re-order object keys, so compare with `assertEquals`.
  - `TestEmailTransport::clearMessages()` is needed between two phases of one test.
  - Run the secrets check after `git add`.
- **Result**: **285 tests, 1593 assertions OK** (`REQUIRE_TENANT_DB_TESTS=1`). PHPStan L8 clean, PHPCS clean (long lines wrapped), secrets check clean on staged files.

### Manual check note
- The alpha owner's password is no longer the one set during Phase 03 testing (the user may have changed it), so the user's account was not touched. The walk-through was done on gamma instead (below).

### Step 6 — Admin SPA (2026-12-03)
- `app/navigation.ts`: one navigation list with permissions, and `visibleNavigation()`. `AdminLayout` now has a sidebar (sections Team / Store; collapses on small screens) with the user menu in the top bar. `/admin` opens the new **Dashboard** (store summary + setup checklist).
- `modules/settings`: `SettingsLayout` (tabs filtered by permission, index opens the first allowed tab), `SettingsGroupPage` (general / regional / storefront drawn from the server's field definitions and option lists; read-only without `settings.manage`), `AddressesPage`, `HistoryPage`, `IntegrationsPage` (cards + "coming in later phases"), `IntegrationPage`:
  - enable switch and fields rendered from the definition
  - read-only platform values
  - write-only password field: never prefilled; empty keeps the stored value
  - test button showing the last result
  - Remove credential
- Shared: `SelectField`, `TextAreaField`, `CheckboxField`; `Pagination` type moved to the API client.
- Tests: `SettingsScreens.test.tsx` (8): navigation filtering, save + field errors, option lists, read-only mode, first allowed tab, secrets never shown and sent only when typed, test + remove credential, storage read-only values, dashboard checklist. **36 vitest tests pass**; `tsc -b` and oxlint clean; production build OK.

### Step 7 — Docs (2026-12-03)
- New `docs/STORE_SETTINGS.md`.
- Updated: API_STANDARDS §11, SECURITY §11, DATABASE_DESIGN §7, DATABASE_RELATIONSHIPS, AUTH_ARCHITECTURE (permissions), DEPLOYMENT (env, IAM policy, migrate), DEPENDENCIES, TESTING_STRATEGY §6, README.

### Manual check through Apache on gamma (2026-12-03)
- Gamma had no store admin. `bin/cake user invite-owner` created `owner@gamma.test`, and the invitation link was accepted. The password was given to the user in the chat only; it is in no file.
- Signed in: Super Admin has all 10 permissions.
- Settings were saved and the storefront set to maintenance (public `/api/v1/tenant` showed it).
- An address was added and became primary.
- SMTP was saved with a password:
  - the response shows `configured: true` and not the value
  - the database holds `v1:` ciphertext
  - no audit row or log file contains the value
- The SMTP test against an unreachable local port answered "Could not connect to 127.0.0.1:2525…".
- The storage test answered "Storage is not configured on the server" (no bucket configured locally).
- The dashboard checklist showed profile and address done; `/admin/settings/general` returned 200.
- Afterwards the storefront was set back to open and the test SMTP credential removed.
- Slip caught: the first draft of this log and of the record contained the gamma password. The classifier blocked the log write, the record was corrected, and no file contains it.

### Final checks (2026-12-03)
- PHPUnit **285 tests / 1593 assertions OK** (`REQUIRE_TENANT_DB_TESTS=1`), PHPStan L8 no errors, PHPCS clean, secrets check clean on all staged files; vitest 36 passed, `tsc`, oxlint, build OK.
- Record: [PHASE_04_RECORD.md](PHASE_04_RECORD.md). Tracker → **Awaiting review**.

### Commit and approval (2026-12-04)
- User: "commit" → `6f61c32` (75 files; secrets check clean on staged files).
- User: "approve" → Phase 04 marked **Complete**. CI runs when the user pushes.
