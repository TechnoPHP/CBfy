# Phase 04 — Completion Record

**Phase:** Store administration & site settings
**Status:** Complete — implemented 2026-12-03, approved by the user 2026-12-04 ("approve"). Committed in `6f61c32`; CI pending push.

## 1. Summary

The store admin now opens on a **Dashboard**:
- the store's name and storefront status
- a setup checklist: profile, address, email, roles, admins

A **sidebar** shows each admin only the areas their role allows.

**Settings** has six sections:
- **General**: business name, contacts, support.
- **Addresses**: one or more; one is primary.
- **Regional**: language, time zone, currency. A new store defaults to English (India), India time, ₹ INR.
- **Storefront**: open or maintenance, with a message.
- **Integrations**:
  - **media storage**: the platform bucket and the store's own folder, read-only, plus upload limits and a test
  - **email (SMTP)**: the password is encrypted and never shown again; there's a connection test and an optional test email
  - **Google Maps** and **Google Analytics**: public IDs; Analytics needs visitor consent by default
- **History**: who changed what.

**Who can change it**: four new permissions, which the Super Admin can give to the roles they create.

**Store email**: once the store's SMTP is enabled and has passed a test, every store email goes through it. If it then fails, the integration shows an error instead of quietly sending from the platform.

## 2. Files

### Ecommerce: new

**Tenant migrations**
- `config/Migrations/Tenant/20261203230000_CreateSiteSettings.php`
- `config/Migrations/Tenant/20261203230100_CreateBusinessAddresses.php`
- `config/Migrations/Tenant/20261203230200_CreateIntegrationConfigurations.php`

**Tables**
- `src/Model/Table/{SiteSettings, BusinessAddresses, IntegrationConfigurations}Table.php`

**Settings services** (`src/Settings/`)
- `SettingsCatalog.php`, `SettingsService.php`, `AddressService.php`, `DashboardService.php`

**Secrets** (`src/Settings/Secret/`)
- `SecretStore.php`, `EncryptedSecretStore.php`, `SecretStoreException.php`

**Integrations** (`src/Settings/Integration/`)
- `IntegrationCatalog.php`, `IntegrationService.php`, `IntegrationTester.php`, `TestResult.php`, `SmtpTester.php`, `StorageTester.php`

**Storage**
- `src/Storage/TenantStorage.php`

**Controllers**
- `src/Controller/Api/V1/Admin/{Dashboard, Settings, Addresses, Integrations}Controller.php`

**Frontend**
- `frontend/src/app/navigation.ts`
- `frontend/src/modules/dashboard/DashboardPage.tsx`
- `frontend/src/modules/settings/`:
  - `api.ts`, `status.ts`
  - `SettingsLayout.tsx`, `SettingsGroupPage.tsx`, `AddressesPage.tsx`, `HistoryPage.tsx`
  - `IntegrationsPage.tsx`, `IntegrationPage.tsx`
  - `SettingsScreens.test.tsx`

**Tests**
- `tests/TestCase/Settings/{EncryptedSecretStoreTest, TenantStorageTest, CatalogsTest}.php`
- `tests/TestCase/Controller/Api/V1/Admin/{SettingsApiTest, IntegrationsApiTest}.php`

**Docs**
- `docs/STORE_SETTINGS.md`
- `docs/IMPLEMENTATION/PHASE_04_{PLAN, PLANNING_LOG, IMPLEMENTATION_LOG, RECORD}.md`

### Ecommerce: changed

| Area | Files and change |
|---|---|
| Dependencies | `composer.json` / `composer.lock`: `aws/aws-sdk-php` 3.411.1 |
| Config | `config/app.php`: `StoreSettings`, `Storage.s3`, `Auth.limits.integration_test` |
| | `config/.env.example` |
| | `config/routes.php`: 15 routes |
| Backend | `src/Auth/Permission.php`: 4 permissions with labels |
| | `src/Auth/AuthNotifier.php`: store SMTP routing |
| | `src/Application.php`: DI |
| | `src/Controller/Api/V1/TenantController.php`: storefront status |
| Frontend | `frontend/src/app/{AdminLayout, routes}.tsx` |
| | `frontend/src/shared/api/client.ts`: `Pagination` |
| | `frontend/src/shared/ui/Form.tsx`: Select / TextArea / Checkbox fields |
| | `frontend/src/modules/auth/api.ts`: permission names |
| | `frontend/src/modules/staff/api.ts` |
| Tests | `tests/bootstrap.php`: settings key, no bucket |
| | `tests/TestSuite/{AuthTestCase, TestTenants}.php`: PUT; new tables emptied |
| | `tests/TestCase/Controller/TenantHttpTest.php` |
| | `tests/TestCase/Migrations/TenantAuthSchemaTest.php` |
| Docs | API_STANDARDS, SECURITY, DATABASE_DESIGN, DATABASE_RELATIONSHIPS, AUTH_ARCHITECTURE, DEPLOYMENT, DEPENDENCIES, TESTING_STRATEGY, README, PHASE_TRACKER |

### Onboarding
No changes (P4-D6).

### Local environment (not in git)
- `config/.env`: a new `TENANT_SETTINGS_KEY` was generated and appended.
- The `webroot/build` folder was rebuilt.
- Gamma now has the store admin `owner@gamma.test` (see §8).

## 3. Migrations and schema

- Three tenant tables: `site_settings`, `business_addresses`, `integration_configurations` ([DATABASE_DESIGN.md §7](../DATABASE_DESIGN.md)).
- Applied to alpha, beta, gamma and delta.
- Migrate → rollback → migrate is tested (`TenantAuthSchemaTest`).
- No core-database changes.

## 4. APIs and permissions

**Endpoints** (under `/api/v1/admin`): [API_STANDARDS.md §11](../API_STANDARDS.md).
- `GET /dashboard`
- `GET|PATCH /settings`
- `GET /settings/history`
- `GET|POST /settings/addresses`, `PATCH|DELETE /settings/addresses/{id}`
- `GET /integrations`
- `GET|PUT /integrations/{code}`
- `POST /integrations/{code}/test`
- `DELETE /integrations/{code}/credential`

`GET /api/v1/tenant` now also returns `storefront`.

**Permissions**: `settings.view`, `settings.manage`, `integrations.view` and `integrations.manage`. They are grantable by the Super Admin, and Super Admin has them automatically.

## 5. Frontend

- **Layout**: a sidebar showing only what the admin's permissions allow.
- **Dashboard**: the setup checklist.
- **Settings**: tabs for General, Addresses, Regional, Storefront, Integrations and History.
- **One screen per integration**:
  - an enable switch and the integration's fields
  - the platform's values shown read-only
  - write-only secret fields
  - Test connection, showing the last result
  - Remove credential
- **Read-only mode**: an admin without the manage permission sees values but no controls.
- **Accessibility**: labelled fields and focused error summaries, as in Phase 03.

## 6. Tests and exact results (2026-12-03, local)

**Ecommerce backend**
- `REQUIRE_TENANT_DB_TESTS=1 vendor/bin/phpunit`: **OK (285 tests, 1593 assertions)**.
- That is 35 new tests (16 unit, 19 HTTP) plus 2 updated.
- PHPStan level 8: **No errors**.
- PHPCS: **clean**.
- Secrets check on all staged files: **No secrets detected**.

**Ecommerce frontend**
- vitest: **36 passed** (8 new).
- `tsc -b`, oxlint: clean.
- Production build: OK.

**Manual check through Apache on gamma** (details in the implementation log)
- Settings, address, maintenance mode and the public status all work.
- The SMTP password is stored encrypted and appears in no response, log or audit entry.
- Both connection tests fail safely with clear messages, because there's no local mail server or bucket.
- The dashboard checklist is correct.

## 7. Acceptance criteria (phase brief §10)

| Criterion | Status | Evidence |
|---|---|---|
| Tenant A only reads/updates A's settings | Met | `SettingsApiTest::testStoresDoNotSeeEachOthersSettings`; alpha's session on beta → 401 |
| Tenant B can't access A's configuration or secret references | Met | `IntegrationsApiTest::testACopiedSecretCannotBeUsedByAnotherStore` (a sealed value copied into beta can't be opened; no tester call) |
| Secret values never returned to the browser | Met | Every integration test checks responses for the plain value and the ciphertext; SPA fields never prefilled (frontend test) |
| Secret values not in logs or audit records | Met | Logs captured and audit rows scanned in the save / replace / test / remove / send-failure tests; manual check on gamma |
| AWS storage identifies the approved bucket and tenant prefix | Met | Read-only bucket / region / folder `<uuid>/` from server config; store input for them refused; `TenantStorage` refuses traversal and writes only under the prefix (AWS mock) |
| SMTP saved and safely tested without revealing the password | Met | Save / test / replace / remove tests; safe messages ("Could not connect…", "refused the sign-in…"); real check on gamma |
| Maps / Analytics handled as public vs private | Met | Browser key and GA/GTM IDs are validated public values, no secret fields; consent default on; nothing loaded in the admin |
| Integration settings extensible | Met | `IntegrationCatalog::register()` test, with no schema change; "coming later" list |
| Existing regression tests pass | Met | 285 / 285 |

## 8. Outstanding issues, limitations, deferred items

**Plan deviations** (in the implementation log):

| ID | Deviation |
|---|---|
| D3 | Currencies come from a fixed list of the active ISO 4217 codes. |
| D4 | Maps and Analytics have no connection test; their values are format-checked on save. |
| D5 | If a send fails through the store's SMTP, the integration turns to error. Store email then goes through the platform's default again until the store's SMTP passes a new test. |

**Things to know**
- **Media storage isn't configured locally.** To test it, add the platform bucket and AWS keys you use for Onboarding to `config/.env`: `STORAGE_S3_BUCKET` (e.g. `demo-jeru1`), `STORAGE_S3_REGION`, `AWS_ACCESS_KEY_ID` and `AWS_SECRET_ACCESS_KEY`. The storage test will then write, read and delete a file in the store's folder.
- **A real SMTP send** wasn't possible locally (no mail server). It's covered by tests with a fake server and by the safe failure on gamma.
- **New gamma store admin**: `owner@gamma.test` (Super Admin) at http://gamma.shopify.local/admin. The password was given to you in the chat, not in any file. Please change it, or tell me to remove the account.
- **Not done yet**:
  - The storefront doesn't use Maps, Analytics or the maintenance status yet (Phases 05, 06 and 20).
  - Product image uploads come in Phase 07.
  - There's no Onboarding access to store settings (P4-D6).
  - Multi-currency and a GCP Secret Manager implementation are left for later.
- **Currency**: changing the default currency after orders exist should be locked in Phases 13/14.
- **Push needed**: CI hasn't run on Phase 04 yet.

## 9. What Phase 05 can rely on

- `SettingsService` and `SettingsCatalog` for store-wide settings: locale, time zone and currency are available to themes and formatting.
- The public `GET /api/v1/tenant` storefront status, for maintenance pages.
- `TenantStorage` for theme and media files under `<uuid>/themes/`.
- `IntegrationCatalog` for any new integration.
- The navigation list, to add new admin areas with their permissions.

## 10. Confirmation

Phase 04 is implemented and the tests above pass. Phase 05 was not started.

Approved by the user on 2026-12-04. Committed in `6f61c32`; the user pushes.
