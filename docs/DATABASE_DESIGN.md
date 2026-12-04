# Database Design

## 1. Databases

| Database | Purpose | Status |
|---|---|---|
| `ecommerce_core_dev` / `_test` (core) | Platform-level, **non-tenant** data owned by the ecommerce app: idempotency/nonces, local tenant registry copy (`tenants`, `tenant_domains`) | **Implemented** (Phases 01–02) |
| `tnt_<websitename>[_N]` (one per tenant) | All tenant business data. Created by the Onboarding app (dev: `bin/cake tenant provision-dev`); schema from `config/Migrations/Tenant` | **Implemented** (Phase 02: databases, accounts, migration runner; Phase 03: roles, store admins, customers, auth tokens, sessions, audit log) |
| Onboarding `master` registry | Tenant lifecycle, owned by the SaaS Onboarding app | External; pushes signed state to ecommerce ([REGISTRY_CONTRACT.md](REGISTRY_CONTRACT.md)) |

Never put tenant business records in the core database.

## 2. Accounts (least privilege)

| Account | Rights | Used by |
|---|---|---|
| `ecom_app` | SELECT/INSERT/UPDATE/DELETE on core dev DB | Runtime (`default` connection) |
| `ecom_migrator` | DDL + DML on core dev and test DBs; no GRANT OPTION, no global privileges | `composer migrate*` (`migrator` connection), PHPUnit fixtures (`test`) |
| Tenant `<db>_app` | SELECT/INSERT/UPDATE/DELETE on its own `tnt_*` DB only | Runtime `tenant` connection (TenantConnectionManager) |
| Tenant `<db>_mig` | DML + CREATE/ALTER/DROP/INDEX/REFERENCES/VIEW/LOCK on its own DB | `bin/cake tenant migrate` (temporary `tenant_migrator` connection) |
| `ecom_provisioner` (**dev/test only**) | `CREATE USER` + ALL on `tnt\_%`.* WITH GRANT OPTION | `bin/cake tenant provision-dev`, PHPUnit test tenants. Must not exist in production. |

Setup: `scripts/sql/phase01_create_core_databases.sql` and (dev/test) `scripts/sql/phase02_create_tenant_provisioner.sql` (passwords passed as session variables, not stored in the files). CI verifies the core runtime user **cannot** run DDL; PHPUnit verifies a tenant runtime user cannot run DDL or reach another tenant's DB. Tenant GRANT statements escape `_` (a wildcard in MySQL grant DB names).

## 3. Conventions

- Engine InnoDB, charset `utf8mb4`, collation `utf8mb4_0900_ai_ci`. Connection timezone UTC.
- Table names plural `snake_case`; PK `id` BIGINT UNSIGNED auto-increment (internal), plus a public `uuid` where a record is exposed externally.
- Timestamps `created` / `modified` (CakePHP Timestamp behaviour), DATETIME in UTC.
- Money: DECIMAL(19,4) or integer minor units + currency, decided in Phase 08. Never FLOAT.
- Foreign keys declared in migrations; explicit `ON DELETE` (RESTRICT by default for business data).
- Index names `ix_<table>_<cols>`; unique `uq_<table>_<cols>`; FK `fk_<table>_<col>`.
- Soft delete only where business rules need history (decided per module).

## 4. Migrations

- Core: `config/Migrations/`, run with `composer migrate` (migrator account).
  `composer migrate:rollback`, `composer migrate:status`.
- Tenant: `config/Migrations/Tenant/`, run per tenant with that tenant's migrator account: `bin/cake tenant migrate --tenant <uuid>` or `--all` (also run by the signed setup API). After every run the system roles are synced from code (`RoleCatalog::sync()`).
- File name `YYYYMMDDHHMMSS_VerbNoun.php`; prefer reversible `change()`; irreversible migrations must say so in their docblock.
- Every migration is run → rolled back → run again before merge (CI does this for core).
- Review generated SQL before production; never edit an applied migration, add a new one.

## 5. Tables

### `idempotency_keys` (core) — Implemented, Phase 01

Platform-level idempotency (e.g. retried server-to-server calls from the Onboarding app). Not for tenant orders or payments.

| Column | Type | Null | Notes |
|---|---|---|---|
| id | BIGINT UNSIGNED AI | no | PK |
| scope | VARCHAR(64) | no | Operation namespace, e.g. `onboarding.tenant_setup` |
| idempotency_key | VARCHAR(255) | no | Client-supplied key |
| request_hash | CHAR(64) | no | SHA-256 of canonical request; mismatch on replay → 409 `CONFLICT` |
| status | VARCHAR(16) | no | `processing` (default) / `completed` / `failed` |
| response_status | SMALLINT UNSIGNED | yes | Stored HTTP status for replay |
| response_body | JSON | yes | Stored client-safe response for replay; no secrets |
| locked_until | DATETIME | yes | Processing lease (crash recovery) |
| expires_at | DATETIME | no | Cleanup horizon |
| created, modified | DATETIME | no | |

Indexes: PK `id`; unique `uq_idempotency_keys_scope_key (scope, idempotency_key)`; `ix_idempotency_keys_expires_at`.
The service that uses this table and the cleanup job are added with the first consumer.

### `tenants` (core) — Implemented, Phase 02

Local, encrypted copy of the tenant registry. Written only by `TenantRegistryWriter` (signed push / dev provisioning).

| Column | Type | Null | Notes |
|---|---|---|---|
| id | BIGINT UNSIGNED AI | no | PK |
| uuid | VARCHAR(50) | no | Onboarding `tenants.uuid`; unique `uq_tenants_uuid` |
| display_name | VARCHAR(150) | yes | |
| status | VARCHAR(20) | no | `provisioning`/`active`/`suspended`/`terminated`/`error`; `ix_tenants_status` |
| db_name | VARCHAR(64) | no | `tnt_<websitename>[_N]`, immutable; unique `uq_tenants_db_name` |
| db_host, db_port | VARCHAR(255), SMALLINT UNSIGNED | no | |
| db_app_user / db_app_password_enc | VARCHAR(32) / TEXT | no | runtime account; password `<keyId>:<base64>` (libsodium secretbox) |
| db_migrator_user / db_migrator_password_enc | VARCHAR(32) / TEXT | no | migration account; encrypted |
| registry_version | BIGINT UNSIGNED | no | monotonic from Onboarding; older pushes ignored |
| synced_at, created, modified | DATETIME | no | UTC |

### `tenant_domains` (core) — Implemented, Phase 02

| Column | Type | Null | Notes |
|---|---|---|---|
| id | BIGINT UNSIGNED AI | no | PK |
| tenant_id | BIGINT UNSIGNED | no | FK `fk_tenant_domains_tenant_id` → `tenants.id` ON DELETE/UPDATE RESTRICT |
| host | VARCHAR(253) | no | normalised; **unique across all tenants** `uq_tenant_domains_host` |
| domain_type | VARCHAR(20) | no | `platform_subdomain` / `custom` |
| is_primary | BOOL | no | exactly one per tenant (validated by the writer) |
| is_active | BOOL | no | inactive = behaves like an unknown host |
| created, modified | DATETIME | no | |

`idempotency_keys` is also used for signed-request nonces: scope `registry.push`, key `<keyId>:<nonce>`, expires after 10 minutes.

## 6. Tenant database tables — Implemented, Phase 03

First real tenant tables (`config/Migrations/Tenant/20261203200000…200300`). They exist in **every** `tnt_*` database; nothing here ever references another tenant. All `utf8mb4_0900_ai_ci`, InnoDB, `created`/`modified` UTC. Design and rules: [AUTH_ARCHITECTURE.md](AUTH_ARCHITECTURE.md).

### `roles`
| Column | Type | Notes |
|---|---|---|
| id | INT UNSIGNED PK | |
| code | VARCHAR(50) | unique `uq_roles_code` (`super_admin`, store roles `custom_<name>`) |
| name, description | VARCHAR(100), VARCHAR(255) NULL | name unique `uq_roles_name` (Addendum A) |
| scope | VARCHAR(20) | `store` (dealer roles: Phase 10) |
| is_system | BOOL | 1 only for Super Admin (Owner), upserted from `App\Auth\RoleCatalog` after every tenant migration; every store-created role has 0 (Addendum B). `is_customized` (Addendum A) was removed by `DropRoleCustomization`. |
| sort_order | INT | catalog order |

### `role_permissions`
PK (`role_id`, `permission`); `role_id` FK → `roles.id` ON DELETE CASCADE. `permission` = code from `App\Auth\Permission` (VARCHAR(100)). Written by `RoleCatalog::sync()` (Super Admin) and `RoleService` (roles created by the Super Admin).

### `staff_users` (store admins)
| Column | Type | Notes |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| uuid | CHAR(36) | public id, unique |
| email | VARCHAR(254) | lowercase, unique `uq_staff_users_email` (per store) |
| name | VARCHAR(120) | |
| password_hash | VARCHAR(255) NULL | argon2id; NULL until the invitation is accepted |
| status | VARCHAR(20) | `invited` / `active` / `disabled`; indexed |
| role_id | INT UNSIGNED | FK → `roles.id` ON DELETE RESTRICT (one role per admin) |
| last_login_at, password_changed_at, locked_until | DATETIME NULL | |
| failed_logins | INT UNSIGNED | lockout counter (reset on success) |

### `customers` (authentication core; Phase 10 adds profiles, addresses, companies)
Same pattern: `uuid`, `email` (unique, lowercase), `first_name`, `last_name`, `password_hash` (argon2id, NOT NULL), `status` (`pending_verification` / `active` / `disabled`), `email_verified_at`, `last_login_at`, `password_changed_at`, `failed_logins`, `locked_until`.

### `staff_auth_tokens` / `customer_auth_tokens`
| Column | Type | Notes |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| staff_user_id / customer_id | BIGINT UNSIGNED | FK → account, ON DELETE CASCADE |
| purpose | VARCHAR(30) | staff: `invitation`, `password_reset`; customer: `password_reset`, `email_verification` |
| token_hash | CHAR(64) | SHA-256 of the raw token; unique. The raw token exists only in the email link |
| expires_at, used_at | DATETIME, DATETIME NULL | single use; issuing a new token sets `used_at` on older unused ones |

### `staff_sessions` / `customer_sessions`
| Column | Type | Notes |
|---|---|---|
| id | CHAR(64) PK | SHA-256 of the session cookie value |
| staff_user_id / customer_id | BIGINT UNSIGNED | FK → account, ON DELETE CASCADE; indexed (revoke-all) |
| tenant_uuid | VARCHAR(50) | the session is refused if it does not match the store serving the request |
| expires | INT UNSIGNED | idle expiry (unix); indexed (garbage collection) |
| absolute_expires | INT UNSIGNED | hard end of the session |
| ip, user_agent | VARCHAR(45), VARCHAR(255) NULL | for the user's own reference / audits |

### `audit_events`
| Column | Type | Notes |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| occurred_at | DATETIME | indexed |
| actor_type | VARCHAR(20) | `staff` / `customer` / `platform` / `system` |
| actor_ref | VARCHAR(64) NULL | staff/customer id, Onboarding user id (platform), NULL for anonymous |
| action | VARCHAR(64) | e.g. `staff.login.failed`; index (`action`, `occurred_at`) |
| target_type, target_id | VARCHAR(40), VARCHAR(64) NULL | |
| ip, request_id | VARCHAR(45), VARCHAR(64) NULL | |
| metadata | JSON NULL | never secrets (filtered by `AuditLogger`) |

Append-only by convention (the application never updates or deletes rows). Retention policy: to be decided before production (likely Phase 25).

## 7. Tenant database tables — Implemented, Phase 04

Design: [STORE_SETTINGS.md](STORE_SETTINGS.md).

### `site_settings`
`id`, `setting_group` VARCHAR(50), `setting_key` VARCHAR(100), `setting_value` JSON NULL, timestamps; **UNIQUE** (`setting_group`, `setting_key`). Non-secret values only; allowed keys defined by `App\Settings\SettingsCatalog`.

### `business_addresses` (store **locations**; extended in Phase 05 Addendum A)
`id`, `label`, `type` (`registered|warehouse|pickup|other`), `line1`, `line2`, `city`, `region`, `postal_code`, `country_code` CHAR(2) ISO 3166-1, `phone`, `is_primary` (exactly one while any exist, kept by `AddressService`), timestamps.

### `integration_configurations`
| Column | Notes |
|---|---|
| `integration_code` | UNIQUE (`storage`, `smtp`, `google_maps`, `google_analytics`, later phases add more) |
| `enabled`, `environment` (`development|staging|production`), `status` (`not_configured|configured|error`) | |
| `settings` JSON | validated non-secret configuration |
| `secrets_enc` TEXT NULL | sealed secrets (`v1:` + XChaCha20-Poly1305, bound to store uuid + code); never returned |
| `secret_fields` JSON | names of the secrets that are set |
| `last_tested_at`, `last_test_status` (`ok|failed`), `last_test_message` | safe text only |

Configuration history uses `audit_events` (`settings.updated`, `address.*`, `integration.updated|secret_replaced|secret_removed|tested`).

## 8. Tenant database tables: Implemented, Phase 05

Design: [STOREFRONT_DESIGN.md](STOREFRONT_DESIGN.md) §5.

### `store_themes`
`id`, `uuid` UNIQUE, `name` VARCHAR(60) UNIQUE, `base_theme_code` (the platform theme it was copied from), `tokens` JSON (validated by `App\Storefront\Design\ThemeTokens`), `created_by` (staff id, no FK), timestamps.

### `design_drafts` (one row per store)
`id`, `layout_code`, `layout_settings` JSON **keyed by layout code**, `theme_source` (`platform|store`), `theme_ref` (theme code or store theme uuid), `tokens` JSON, `revision` INT (optimistic locking: stale save/publish → 409), `updated_by`, timestamps.

### `design_publications` (append-only version history)
`id`, `version_no` UNIQUE, `layout_code`, `layout_version`, `layout_settings` JSON (that layout only), `theme_source`, `theme_ref`, `theme_name`, `tokens` JSON (**snapshot**), `source` (`publish|rollback`), `rolled_back_from`, `note`, `published_by`, `published_at`. The live design is the highest `version_no`.

### `storefront_assets`
`id`, `kind` (`logo|favicon`), `path` UNIQUE (relative to `<store uuid>/`), `content_type`, `bytes`, `width`, `height`, `sha256`, `original_name` (display only), `uploaded_by`, `created`.

Changes are audited in `audit_events` (`design.draft_saved|draft_discarded|published|rolled_back|theme_created|theme_updated|theme_deleted|asset_uploaded|asset_deleted`).

### Addendum A: `business_addresses` columns (migration `20261204110000_AddLocationFieldsToBusinessAddresses`)
`type` also accepts `store` (shop/branch). New columns:
- `email`
- `latitude`, `longitude` DECIMAL(9,6)
- `opening_hours` JSON (`{days: {mon…sun: {open, close} | null}, note}`)
- `show_in_footer`, `show_in_locator`, `pickup_available` (all default 0)
- `is_active` (default 1)

Existing rows got `show_in_footer = is_primary`. Phases 13, 16 and 18 use these locations for pick-up and stock (CR-02).

Media storage settings and keys live in `integration_configurations` (`storage`: settings JSON + `secrets_enc`).

## 9. Tenant database tables: Implemented, Phase 06

Details: [CMS.md](CMS.md). Migrations `config/Migrations/Tenant/20261204120000` … `20261204120400` (migrate → rollback → migrate tested).

### `pages`
Draft and lifecycle of each page: `uuid`, `is_home` (1 or NULL, UNIQUE: one home page), `status` (active / archived), `archive_action` (gone / redirect), `archive_redirect`, draft fields `title`, `slug` (UNIQUE; NULL for the home page), `template`, `seo_title`, `seo_description`, `noindex`, `featured_media_id`, `content` (JSON), `revision` (optimistic lock), `created_by`, `updated_by`, timestamps.

### `page_versions` (append-only)
`page_id` (FK → pages, cascade), `version_no` (UNIQUE per page), snapshot of the page fields and `content` (NULL for an unpublish marker), `go_live_at` (index with `page_id`), `source` (publish / rollback / unpublish), `rolled_back_from`, `note`, `published_by`, `published_at`; `cancelled_at`, `cancelled_by` (only for a scheduled version cancelled before going live; the only update ever made).

### `menus`, `menu_items`
`menus`: `uuid`, `name`, `location` (header / footer, UNIQUE). `menu_items`: `menu_id` (FK cascade), `parent_id` (self FK cascade, **no depth limit**), `position`, `label`, `link_kind` (page / home / stores / url / source), `source` (categories), `page_id`, `url`, `new_tab`.

### `redirects`
`from_path` (UNIQUE), `to_path`, `status_code` (301 / 302), `source` (auto / manual), `page_id`, `created_by`, timestamps.

### `media_usages`
`media_id`, `owner_type` (page_draft / page_version), `owner_id`; PK on all three. Kept up to date by the page service. Design usage is read from the design tables (Phase 05).

### `contact_messages`, `newsletter_subscribers`
Messages: `uuid`, `page_id`, `name`, `email`, `phone`, `message`, `status` (new / read / archived), `ip_hash`, timestamps. Subscribers: `uuid`, `email` (UNIQUE), `name`, `status` (subscribed / unsubscribed), `consent_text`, `consented_at`, `source_page_id`, `ip_hash`, `unsubscribed_at`, timestamps.

### `storefront_assets` (changed)
Kind `image` (media library) next to logo / favicon; new `alt_text`, `title`; index `kind, id`.
