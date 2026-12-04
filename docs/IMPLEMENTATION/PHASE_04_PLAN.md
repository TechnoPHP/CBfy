# Phase 04 — Implementation Plan: Store Administration & Site Settings

**Status:** **Approved** by the user 2026-12-03 (incl. the §12 dependency and §9 defaults).

**Inputs:**
- `MASTER_REQUIREMENTS.md`
- `phases/PHASE_04_TENANT_ADMIN.md`
- Phases 01–03 code
- [PHASE_04_PLANNING_LOG.md](PHASE_04_PLANNING_LOG.md)

**Decisions:**
- P4-D1: secrets encrypted in the store database, key in the server environment
- P4-D2: platform S3 bucket, read-only for the store
- P4-D3: folder `<store uuid>/`
- P4-D4: settings permissions grantable by the Super Admin
- P4-D5: store SMTP used for all store emails
- P4-D6: no Onboarding access to settings for now

---

## 1. What the store admin gets

- **Dashboard** (new `/admin` home):
  - store name and storefront status
  - a **setup checklist**: profile completed, address added, email configured and tested, a role created, an admin invited
  - shortcuts the user has permission for
- **Navigation**: a sidebar grouped by area, replacing the top bar:
  - Dashboard
  - Store admins, Roles
  - Settings
  - System status

  Each item is shown only with its permission. Hiding is convenience; the server decides.
- **Settings**:
  - **General**: business and legal name, contact email/phone, support email/phone, website.
  - **Addresses**: one or more business addresses (registered office, warehouse, pick-up, other); one is primary.
  - **Regional**: locale, time zone, default currency.
  - **Storefront**: status *Open* or *Maintenance* with a message. The admin keeps working either way. This is separate from the platform's suspend/terminate, which stays with Onboarding.
  - **Integrations**:
    - Media storage (S3)
    - Email (SMTP)
    - Google Maps
    - Google Analytics
    - Other (a list of integrations coming in later phases)
  - **History**: who changed which setting and when. Secret values are never shown.

## 2. Reuse from Phases 01–03

| Component | Reused for |
|---|---|
| Tenant migrations, `TenantAwareTable`, `AuthTestCase` | New tenant tables; real store-database tests (alpha/beta isolation) |
| `Permission` catalog + role editor | New permissions appear automatically for the Super Admin to grant (P4-D4) |
| `_permission` routes, `RequestPolicy`, CSRF, `AuthenticatedApiController` | All new endpoints |
| `AuditLogger` / `audit_events` | Configuration history (one audit trail; secret-looking keys are already dropped) |
| libsodium (`CredentialCipher` pattern) | Secret encryption (§4) |
| `AuthNotifier` / `AuthMailer` | Switched to the store's SMTP when configured (P4-D5) |
| SPA `useAuth().can()`, `RequirePermission`, `Form`, `StateViews`, `fakeServer` | Settings screens and tests |

## 3. Tenant database schema (new migrations in `config/Migrations/Tenant`)

| Table | Key columns |
|---|---|
| `site_settings` | `id`, `setting_group`, `setting_key`, `setting_value` JSON, timestamps; **UNIQUE** (`setting_group`, `setting_key`). Non-secret values only. Allowed keys, types, defaults and validation live in code (`SettingsCatalog`), so an unknown key can't be stored. |
| `business_addresses` | `id`, `label`, `type` (registered/warehouse/pickup/other), `line1`, `line2`, `city`, `region`, `postal_code`, `country_code` (ISO-3166 alpha-2), `phone`, `is_primary`, timestamps |
| `integration_configurations` | `id`, `integration_code` UNIQUE, `enabled`, `environment` (dev/staging/production, from `APP_ENV`), `status` (`not_configured` / `configured` / `error`), `settings` JSON (non-secret, validated), `secrets_enc` TEXT NULL (encrypted bundle, §4), `secret_fields` JSON (names of the secrets that are set, e.g. `["password"]`, never values), `last_tested_at`, `last_test_status` (`ok` / `failed`), `last_test_message` (safe text), timestamps |

- **History** uses the existing `audit_events` table instead of a separate `integration_configuration_audit_logs` table (deviation: one audit trail for the store):
  - `settings.updated`, `address.created|updated|deleted`
  - `integration.updated`, `integration.secret_replaced`, `integration.secret_removed`, `integration.tested`
  - Each event carries a safe change summary: which keys changed, plus old and new values for non-secret keys, and only "replaced" for secrets.
- **Migrations**: reversible, tested migrate → rollback → migrate. Applied to all stores with `bin/cake tenant migrate --all`.

## 4. Secret handling (P4-D1, brief §6)

- **Encryption**:
  - Secrets (e.g. the SMTP password) are encrypted with **XChaCha20-Poly1305 (libsodium AEAD)**.
  - The key comes from a new server environment variable, `TENANT_SETTINGS_KEY`. Its id is prefixed to the value (`v1:`), so keys can be rotated. It is separate from the Phase 02 database-password key.
  - The ciphertext is **bound to the store uuid and integration code** (associated data). A value copied into another store's database, or onto another integration, can't be decrypted.
- **Interface**: everything goes through a `SecretStore` interface (`put`, `has`, `reveal-for-server-use`, `remove`). The database implementation is the default; a GCP Secret Manager implementation can replace it later without changing callers.
- **Never sent out**:
  - Secrets are never returned to React. Responses contain only `secrets: {"password": {"configured": true}}`.
  - Secrets are never written to logs, audit events, exception messages or exports. Tests scan responses, logs and audit rows for the plain value.
- **Write-only fields**:
  - Leaving a secret field empty keeps the stored value.
  - Typing a new value replaces it (`integration.secret_replaced`).
  - A separate **Remove credential** action deletes all secrets of that integration and disables it.
- **Connection tests**:
  - Tests run on the server and report only "ok / failed" plus a safe reason (e.g. "Authentication failed", "Could not connect to host").
  - They are rate-limited: 5 tests per 10 minutes per integration per store.

## 5. Integrations

Integrations are defined in code by an `IntegrationCatalog`: each has a code, its fields, which fields are secret, validation and a tester. A future integration (payments, tax, shipping, CRM) adds one catalog entry; no schema change and no change to other modules.

| Integration | Store admin can set | Read-only / secret | Test |
|---|---|---|---|
| **Media storage (S3)** (P4-D2/D3) | Upload size limit (default 10 MB, max 50), allowed types (jpg, png, webp, gif; **no SVG**), delivery: public URL or signed (private) URL | **Read-only**: platform bucket, region, the store's folder `<store uuid>/`, CDN domain. All come from server configuration (`STORAGE_S3_BUCKET`, `STORAGE_S3_REGION`, `STORAGE_CDN_URL`) and the trusted store uuid. **No AWS secret in store settings.** | Write, read and delete a small test object inside `<store uuid>/` |
| **Email (SMTP)** (P4-D5) | Host, port, encryption (TLS / STARTTLS / none), username, from name, from email, reply-to | **Secret**: password | Connect and authenticate; optionally send a test email to a recipient the admin enters |
| **Google Maps** | Enabled, **browser API key** (public by design), usage (storefront map, address autocomplete) | Not secret: the screen explains that the key must be restricted by HTTP referrer and API in Google Cloud | Format check only (no call to Google) |
| **Google Analytics** | Enabled, GA4 Measurement ID (`G-…`), optional Tag Manager ID (`GTM-…`), "load only after visitor consent" (default on) | Not secret: public identifiers. No Google passwords or OAuth credentials are ever asked for | Format check only |

**Storage foundation**:
- A server-side `TenantStorage` service writes only under the trusted `<store uuid>/` prefix. The prefix never comes from the browser, and paths containing `..`, absolute paths or other prefixes are refused.
- Phase 04 uses it only for the connection test. Phase 07 (product images) builds on it.
- AWS access comes from the server: an IAM role, or `AWS_ACCESS_KEY_ID`/`AWS_SECRET_ACCESS_KEY` in the environment. It's the same platform bucket Onboarding already uses (`demo-jeru1` today).

**Store email (P4-D5)**:
- All store emails (staff invitations, password resets, customer verification, later order emails) go through the store's SMTP when it is **enabled and its last test passed**. They use the store's from name and from email.
- Otherwise the platform's default transport is used, which is today's behaviour.
- If sending through the store's SMTP fails, the email is logged as failed and the integration's status becomes `error`. There is no silent fallback that would send from a different address.

**Storefront use**: Maps and Analytics settings are stored and validated now. The storefront (Phases 05–06, 20) will read them, and must load Analytics only after consent when that option is on. Analytics is never added to admin pages.

## 6. Permissions (P4-D4: grantable by the Super Admin; Super Admin always has them)

| Code | Allows |
|---|---|
| `settings.view` | See general settings, addresses, regional, storefront status, history |
| `settings.manage` | Change them |
| `integrations.view` | See integrations and their safe status (never secrets) |
| `integrations.manage` | Change integrations, replace or remove credentials, run tests |

- These are **not reserved**: they appear in the role editor under "Store settings" and "Integrations".
- The **dashboard** is open to every signed-in store admin. It shows only what that admin may see.

## 7. APIs (store host, `/api/v1/admin`, staff session + CSRF, every route with `_permission`)

The brief suggests `/api/v1/store/...`. I'll use the existing `/api/v1/admin/...` scope instead (deviation): it already carries staff authentication, CSRF and the route-permission test.

| Method | Path | Permission | Notes |
|---|---|---|---|
| GET | `/dashboard` | authenticated | Store summary + setup checklist + shortcuts the user may see |
| GET | `/settings` | `settings.view` | All groups with values, plus option lists (locales, time zones, currencies, countries) |
| PATCH | `/settings` | `settings.manage` | `{general: {...}, regional: {...}, storefront: {...}}`. Unknown keys → 422 |
| GET / POST | `/settings/addresses` | view / manage | |
| PATCH / DELETE | `/settings/addresses/{id}` | `settings.manage` | Exactly one primary address is kept |
| GET | `/settings/history?page=` | `settings.view` | Settings and integration audit events, newest first |
| GET | `/integrations` | `integrations.view` | Every catalog integration with safe status |
| GET | `/integrations/{code}` | `integrations.view` | Settings + `secrets: {name: {configured}}` + read-only platform values + last test |
| PUT | `/integrations/{code}` | `integrations.manage` | `{enabled, settings: {...}, secrets: {password?: "..."}}`. Empty secret = keep |
| POST | `/integrations/{code}/test` | `integrations.manage` | `{recipient?}`. Rate-limited; returns ok/failed + safe message |
| DELETE | `/integrations/{code}/credential` | `integrations.manage` | Removes secrets and disables the integration |

`GET /api/v1/tenant` (public) additionally returns `storefront_status` and the maintenance message.

## 8. Frontend (admin SPA)

**Layout**:
- A responsive **sidebar layout** (collapses on small screens); the user menu stays in the top bar.
- The navigation is defined in one list, each item with its permission, and that list is tested.

**Screens**:
- Dashboard, with the setup checklist.
- Settings, with sub-navigation: General, Addresses, Regional, Storefront, Integrations, History.
- One screen per integration, each with:
  - an enable switch
  - the non-secret fields
  - read-only platform values (S3)
  - write-only secret fields showing "Password is set — enter a new one to replace it", never filled
  - **Test connection** with the last result and its time
  - **Remove credential**
  - field-level validation errors

**Access**: screens without permission show "Not allowed". Read-only users see the values but get no controls.

**States**: loading, error and empty states, plus accessible forms (the Phase 03 components).

## 9. Defaults I'll use unless you object

| Setting | Default |
|---|---|
| Locale / time zone / currency of a new store | `en_IN` / `Asia/Kolkata` / `INR` (Onboarding works in ₹); the admin can change all three |
| Currency list | ISO 4217 codes from PHP intl; one default currency per store (multi-currency later) |
| Upload limit / types | 10 MB; jpg, png, webp, gif |
| S3 delivery | Public URL via CDN when `STORAGE_CDN_URL` is set, otherwise signed URLs |
| SMTP test | Connect + authenticate; sending a test email is optional |
| Test rate limit | 5 per 10 min per integration per store |
| Maintenance message | "We're updating our store and will be back shortly." |

## 10. Tests (acceptance mapping)

| Criterion | Tests |
|---|---|
| Tenant A only reads/updates A's settings; B can't reach A's configuration or secrets | Real `tnt_testalpha`/`tnt_testbeta`: settings and integrations written on alpha are invisible on beta; alpha's session on beta → 401; alpha's encrypted secret copied into beta's row can't be decrypted (bound to store uuid) |
| Secrets never returned to the browser | Every integration response checked for the plain value and the ciphertext; the secret field is never echoed |
| Secrets not in logs or audit | Capture logs and audit rows during save / replace / test / remove; assert the plain value appears nowhere |
| S3 config identifies the approved bucket and tenant prefix | Read-only values come from server config + store uuid; a client-sent bucket or prefix is ignored or refused; `TenantStorage` refuses paths outside `<uuid>/` (`..`, `/`, another uuid); the S3 test uses the AWS SDK's mock handler |
| SMTP saved and safely tested without revealing the password | Save → status configured; test against a fake SMTP tester (ok / auth failure / unreachable) with safe messages; store emails go through the store transport only when enabled and tested |
| Maps / Analytics handled as public identifiers | Format validation (`G-…`, `GTM-…`, key shape); shown in full; no secret fields |
| Extensible | A test-only catalog entry works with no schema change |
| Permissions | Every new endpoint: allowed with the permission, 403 without; grantable in the role editor; `AuthRoutesTest` covers the new routes |
| Other | Migrations up/down; settings validation (unknown keys, bad currency, time zone or email); one primary address; dashboard checklist; frontend tests for navigation, settings forms, secret fields (never prefilled, replace flow), test button, read-only mode |

## 11. Documentation

- **New**: `docs/STORE_SETTINGS.md`. It covers the settings catalog, the integration catalog and how to add an integration, the secret handling, storage layout and the email routing.
- **Updated**:
  - `SECURITY.md`
  - `API_STANDARDS.md`
  - `DATABASE_DESIGN.md`, `DATABASE_RELATIONSHIPS.md`
  - `AUTH_ARCHITECTURE.md` (new permissions)
  - `DEPLOYMENT.md` (`TENANT_SETTINGS_KEY`, `STORAGE_*`, AWS credentials)
  - `DEPENDENCIES.md`
  - `TESTING_STRATEGY.md`
  - README
- **Phase files**: logs, record, tracker.

## 12. New dependency (approval)

| Package | Why |
|---|---|
| `aws/aws-sdk-php` ^3 | Official AWS SDK for the server-side storage service and the S3 connection test (later used for product images in Phase 07). It includes a mock handler, so tests need no network. |

No frontend dependency.

## 13. Risks and assumptions

| # | Risk / assumption | Mitigation |
|---|---|---|
| A1 | Losing `TENANT_SETTINGS_KEY` makes stored secrets unreadable | Keep it in the secrets manager with backups; key id prefix for rotation; documented like `TENANT_CREDENTIALS_KEY` |
| A2 | Local S3 test needs real AWS credentials and the bucket | You already use them for Onboarding; you'll be asked to add them to `config/.env` (not committed). Without them the test reports "Storage is not configured on the server" |
| A3 | A store's SMTP misconfiguration could block admin emails (password reset) | Store SMTP is used only when enabled **and** its last test passed; the Super Admin can disable it at any time; failures are visible on the integration screen |
| A4 | Changing the default currency after orders exist | Allowed now (no orders yet); Phase 13/14 will lock it once orders exist (noted for those phases) |
| A5 | Google Maps browser key is visible to visitors | By design; the screen and docs require HTTP-referrer and API restrictions in Google Cloud |
| A6 | Delta's files already sit in `demo-jeru1/<uuid>/` (P4-D3) | Same layout, so nothing moves |

## 14. Implementation order (after approval)

1. dependency, config (`TENANT_SETTINGS_KEY`, `STORAGE_*`), new permissions
2. tenant migrations, tables, `SettingsCatalog`, `SettingsService`, addresses
3. `SecretStore` (encrypted DB) + `IntegrationCatalog` + `IntegrationService` + testers (SMTP, S3)
4. `TenantStorage` (prefix-enforced) + store email routing (P4-D5)
5. APIs (dashboard, settings, addresses, history, integrations) + `/tenant` storefront status
6. SPA: sidebar layout + navigation list, dashboard, settings screens, integration screens
7. tests (API, isolation, secrets, permissions, frontend), CI
8. docs, record, tracker

Each step is logged in `PHASE_04_IMPLEMENTATION_LOG.md`.

## 15. Not in Phase 04

- Onboarding access to store settings (P4-D6)
- storefront pages that use Maps / Analytics / maintenance mode (Phases 05–06, 20)
- product image uploads (Phase 07)
- payment, tax and shipping provider settings (their own phases; the catalog is ready for them)
- multi-currency
- GCP Secret Manager implementation (the interface is ready)
