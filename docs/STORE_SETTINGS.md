# Store Settings & Integrations

Status: **Implemented in Phase 04** (2026-12-03). Plan: [IMPLEMENTATION/PHASE_04_PLAN.md](IMPLEMENTATION/PHASE_04_PLAN.md). Decisions P4-D1 … P4-D6: [IMPLEMENTATION/PHASE_04_PLANNING_LOG.md](IMPLEMENTATION/PHASE_04_PLANNING_LOG.md).

Everything here is **per store** and lives in that store's own database. These are not platform (SaaS) settings.

## 1. What the store admin manages

| Area | Where (admin) | Permission |
|---|---|---|
| Dashboard: store summary + setup checklist | `/admin` | every signed-in admin (the checklist shows only items the admin may act on) |
| General: business/legal name, contact and support email/phone, website | Settings → General | `settings.view` / `settings.manage` |
| Locations: offices, shops/branches, warehouses, pick-up points (one primary), with map pin, opening hours, footer / "Our stores" / pick-up / active flags (Phase 05 Addendum A) | Settings → Locations | same |
| Regional: locale, time zone, default currency | Settings → Regional | same |
| Storefront: open / maintenance + message | Settings → Storefront | same |
| History of all settings / address / integration changes | Settings → History | `settings.view` |
| Integrations: media storage, SMTP, Google Maps, Google Analytics | Settings → Integrations | `integrations.view` / `integrations.manage` |

The four permissions are **grantable** (decision P4-D4): the Super Admin gives them to the roles they create, and Super Admin always has them.

Defaults for a new store are `en_IN`, `Asia/Kolkata` and `INR`, with the storefront open.

## 2. Settings catalog (code, not data)

- `App\Settings\SettingsCatalog` defines every group and key: type, default, label, max length, required, and option list. Only these keys can be stored (`site_settings`, unique `(setting_group, setting_key)`); an unknown key gives 422.
- **Option lists**:
  - locales: a curated list with intl display names
  - time zones: `DateTimeZone::listIdentifiers()`
  - currencies: the 156 active ISO 4217 codes, with ICU names
  - countries: ISO 3166-1 alpha-2, from ICU
- `SettingsService::update()` validates partial updates and audits `settings.updated` with each changed key's old and new value (nothing here is secret).
- **Storefront status** is the store's own switch. The platform's suspend/terminate (Onboarding, Phase 02) is separate and wins. The status is public through `GET /api/v1/tenant` → `storefront: {status, maintenance_message}`. The admin keeps working in maintenance mode.

**Adding a setting:**
1. Add the key to `SettingsCatalog::definitions()`; no migration is needed.
2. If it needs a new type or option list, extend `SettingsService::validate()` / `SettingsCatalog::options()` and the SPA's `SettingsGroupPage`.

## 3. Integrations

`App\Settings\Integration\IntegrationCatalog` defines each integration: fields (type, default, validation), **secret** fields, and whether it has a connection test. One row per integration is stored in `integration_configurations`:
- validated non-secret `settings` JSON
- `secrets_enc` (§4)
- `secret_fields` (names only)
- `enabled`, `status` (`not_configured` / `configured` / `error`)
- the last test's time, status and safe message

| Code | Store sets | Read-only / secret | Test |
|---|---|---|---|
| `storage` | **the store's own S3** (Phase 05 Addendum A, P5-D8): bucket, region, folder (default: the store uuid; empty = bucket root), CDN URL (optional), largest upload (1–50 MB, default 10), allowed types (jpg, png, webp, gif; **no SVG**), delivery (public URL / signed links) | **secrets**: AWS access key ID, AWS secret access key | write, read and delete a test file in the configured folder, with the store's keys; readable AWS messages (access denied, no such bucket, wrong region, …) |
| `smtp` | host, port, encryption (STARTTLS / TLS / none), username, from name, from email, reply-to | **secret**: password | connect, TLS, sign in; optionally send a test email |
| `google_maps` | browser API key (public), storefront map, address suggestions | not secret: must be restricted by HTTP referrer and API in Google Cloud | none (format checked on save) |
| `google_analytics` | GA4 Measurement ID, optional Tag Manager ID, "load only after consent" (default **on**) | not secret: public IDs; never a Google password | none (format checked on save) |

**Rules:**
- An integration can be **enabled** only when its required fields (and required secrets) are set.
- Changing any setting or secret **clears the last test**, because it no longer describes the new configuration.
- Tests run on the server, are limited to **5 per 10 minutes per integration per store** (429 + `Retry-After`), and return only ok/failed plus a safe message.
- **Remove credential** deletes all secrets of the integration and disables it.
- The admin's Integrations page also lists what comes later: payments (15), tax (11), shipping (18), marketing email (20), CRM/ERP (24).

**Adding an integration in a later phase:**
1. Add an entry to `IntegrationCatalog::definitions()` (fields, secrets, `testable`).
2. If it is testable, add a tester implementing `IntegrationTester` and route it in `IntegrationService::test()`.
3. The admin screens render it from the definition, with no frontend change for simple field types.
4. No migration is needed.

## 4. Secrets (brief §6, decision P4-D1)

- **Storage**: secrets are sealed by `App\Settings\Secret\SecretStore`. The default `EncryptedSecretStore` encrypts with **XChaCha20-Poly1305** (libsodium AEAD):
  - The key comes from `TENANT_SETTINGS_KEY`, kept in the server environment only and separate from `TENANT_CREDENTIALS_KEY`.
  - The stored value starts with the key id (`v1:`), so keys can be rotated.
  - The associated data is `<store uuid>|<integration code>`: a value copied into another store's database or onto another integration cannot be opened (the API answers 503 "enter it again").
- **Never returned**: secrets are never sent to the browser. The API only says `secrets: {password: {configured: true}}`.
- **Write-only fields**: the SPA's secret fields are never prefilled. An empty field keeps the stored value; a typed value replaces it.
- **Never recorded**: secrets are never logged, audited or put in exception messages. Audit events record only which secret was replaced or removed. Tests scan responses, logs and audit rows for both the plain value and the ciphertext.
- **Production**: a GCP Secret Manager `SecretStore` can replace the default later without changing callers.
- **Losing `TENANT_SETTINGS_KEY`** makes stored secrets unreadable: keep it in the secrets manager with backups. Stores would then have to enter their passwords again.

## 5. Media storage: the store's own S3 (Phase 05 Addendum A, decisions P5-D8 / P5-D9)

> Phase 04's model (decisions P4-D2 / P4-D3: one platform bucket from the server `.env`, read-only for stores) is **superseded**. The `STORAGE_S3_*` / `AWS_*` server settings were removed.

- **Each store configures its own S3** in Settings → Integrations → Media storage:
  - bucket, region, folder, optional CDN URL
  - the AWS access key ID and secret access key, **encrypted** like the SMTP password, write-only and never returned
- **Folder**: defaults to the store uuid, so several stores can share one bucket without mixing files. It can be changed, or left empty for the bucket root.
- `App\Storage\TenantStorageFactory` builds `TenantStorage` from these settings **only when the integration is enabled and complete**.
  - Otherwise uploads answer **409 `MEDIA_STORAGE_NOT_CONFIGURED`**: "Set up media storage first", with a link to the settings (P5-D9).
  - The storefront then shows the store name instead of a logo.
- `App\Storage\TenantStorage`:
  - is the only way to read or write store media; every key is `<folder>/<path>`
  - refuses paths containing `..`, `.`, empty segments, leading `/`, backslashes or control characters
  - returns a CDN URL when configured, otherwise a 15-minute signed URL
- **Recommended IAM policy** (shown in the admin):
  ```json
  {"Effect": "Allow", "Action": ["s3:PutObject", "s3:GetObject", "s3:DeleteObject"],
   "Resource": "arn:aws:s3:::<bucket>/<folder>/*"}
  ```
- **Changing the bucket or folder** leaves existing images where they were. The admin screen warns to upload them again; files are not copied.
- **Storefront CSP** `img-src` allows the store's CDN host, or its bucket's S3 hosts.
- **All store images use it**: logo and favicon (Phase 05), product images (Phase 07), page media (Phase 06).
- **Onboarding**: its template-file copy into the platform bucket no longer reaches stores. This is recorded as a follow-up in CR-02.

## 6. Store email (decision P4-D5)

`App\Auth\AuthNotifier` (and later order and notification mail) picks the transport per email:
- **The store's SMTP**: used when the `smtp` integration is **enabled and its last test passed**. Emails are sent from the store's from address, with its reply-to.
- **Fallback**: otherwise the platform's default transport (`MAIL_TRANSPORT`).
- **On failure**: if a send through the store's SMTP fails, or its stored password can't be read, the email is **not** re-sent from the platform address. Instead the integration turns to `error` ("An email could not be sent through this server. Test the connection again."), and the platform default is used again until the store tests successfully.

## 7. APIs

All endpoints are under `/api/v1/admin` (staff session + CSRF), each route with `_permission`. Request and response shapes: [API_STANDARDS.md §11](API_STANDARDS.md).
