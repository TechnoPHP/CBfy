# Tenant Architecture

Status: **Planned — nothing tenant-specific is implemented in Phase 01.** This file records the target design (master requirements §4) and what was learned about the SaaS Onboarding app, so Phase 02 starts from facts.

## 1. Target rules (master §4)

- One ecommerce database **per tenant**. No shared tables holding several tenants' business data.
- Tenant resolved from the validated request **host** via a trusted registry/internal service. Never from browser-supplied ids, headers or DB names.
- Tenant-specific, **restricted** runtime DB credentials (DML only); never an admin credential at runtime.
- Credentials never reach React, bundles, logs or API responses.
- Tenant context and connections are request-scoped and cannot leak between requests/workers.
- Background jobs carry a trusted tenant reference and re-establish context.
- Unknown/suspended/disallowed tenants are rejected per a documented status policy.
- Both platform subdomains and custom domains are supported.

## 2. What exists in the Onboarding app (inspected read-only, 2026-12-02)

Source: `onboardai-cake/docs/08-services-tenant-provisioning.md`, `02-database-schema.md`, `src/Model/Table/TenantsTable.php`.

- Registry table `tenants` on the onboarding app's `master` connection: `uuid`, `front_url`, `demo_url`, `cdn_folder`, `db` (JSON: host, database, username, password, read/write hosts), `env` (JSON), `status` 1–8 (1 Initialized, 2 CDN created, 3 DB created, 4 Demo, 5 Live DNS, 6 Live, 7 Terminated, 8 Error).
- Tenant DB created on the app's DB server: name `<slug>_db`, user `<slug>_user`, **`GRANT ALL PRIVILEGES`**.
- Schema populated by (a) mysqldump clone of a template tenant DB and/or (b) HTTP POST to an external "tenant service": `{tenant_service_url}/admin/tenant/setup` (header `store-uuid`; body includes owner name/email/password hash, store name, `source_db_uuid`), plus `/admin/tenant/user/update` for owner credential sync.
- Redis routing cache `tenant:<host>` → `{status, env, live_url, demo_url, db}` (includes DB password in plaintext).

## 3. Conflicts to resolve before/in Phase 02

| # | Onboarding behaviour | Master requirement | Proposed resolution (needs approval) |
|---|---|---|---|
| R1 | `GRANT ALL` to tenant user | Restricted runtime creds | Two users per tenant: `*_migrator` (DDL) and `*_app` (DML). Ecommerce runtime uses `*_app` only. |
| R2 | DB name `<slug>_db` | Example `ecommerce_tenant_0001` | Opaque, immutable names (`ecommerce_tenant_<id or uuid>`); slugs can change and leak business names. |
| R3 | Schema via template clone and/or external setup service | Migrations are the schema source of truth | Ecommerce `config/Migrations/Tenant` is authoritative. Template DB (if kept for speed) is rebuilt from migrations. The ecommerce app implements the setup endpoint. |
| R4 | DB password in Redis/registry plaintext | Protect credentials | Registry stores credentials encrypted (libsodium) or ecommerce app fetches via authenticated internal API; cache only non-secret routing data. |
| R5 | `store-uuid` header only | Authenticated server-to-server APIs | HMAC-signed requests (shared secret per environment, timestamp + nonce) or mTLS. Idempotency via `idempotency_keys`. |
| R6 | `HostHeaderMiddleware` (skeleton) allows only `APP_FULL_BASE_URL` host in production | Custom domains + subdomains | Replace with a registry-validated host check in the tenant resolution middleware. |

## 4. Phase 01 groundwork (Implemented)

- Datasource naming: `default` (core runtime), `migrator` (core schema), `test`. Tenant connections will be created dynamically, not configured statically.
- Migration sets separated: `config/Migrations` (core) and `config/Migrations/Tenant` (per-tenant), with non-recursive discovery verified.
- `RequestContext` holds only the request id; tenant context will have its own request-scoped design and tests (two tenants minimum, per README §7).
- `idempotency_keys` (core DB) is for platform-level operations only; tenant business idempotency will live in each tenant DB.
