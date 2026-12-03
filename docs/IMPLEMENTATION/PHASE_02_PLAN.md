# Phase 02 — Implementation Plan: Tenant Resolution & Tenant DB Connection Manager

**Status:** Approved by the user 2026-12-03 (see planning log → Approval). Onboarding-side changes added to scope as a final step (P2-D3 revised).
**Inputs:**
- `MASTER_REQUIREMENTS.md` §3, §4, §10
- `phases/PHASE_02_TENANT_RESOLUTION.md`
- Phase 01 code
- inspection and decisions in `PHASE_02_PLANNING_LOG.md`

**Decisions already made:**
- tenant DB name `tnt_<websitename>`, numeric suffix on clash (P2-D1)
- signed push from Onboarding, with an encrypted local copy (P2-D2)
- ecommerce side only (P2-D3)
- suspended tenants blocked everywhere (P2-D4)

---

## 1. How it works

```mermaid
sequenceDiagram
    participant B as Browser
    participant MW as TenantResolutionMiddleware
    participant R as TenantRegistry (cache → core DB)
    participant CM as TenantConnectionManager
    participant C as Controller/Service
    participant T as tnt_<name> DB
    B->>MW: GET https://mystore.com/admin
    MW->>MW: normalise Host (lowercase, no port, punycode, validate)
    alt platform host (e.g. shopify.local)
        MW->>C: platform context (health, internal API only)
    else tenant host
        MW->>R: findByHost("mystore.com")
        R-->>MW: TenantRecord | null
        alt unknown / inactive domain / terminated
            MW-->>B: 404 (HTML page or TENANT_NOT_FOUND)
        else provisioning / error
            MW-->>B: 503 TENANT_UNAVAILABLE + Retry-After
        else suspended
            MW-->>B: 503 TENANT_SUSPENDED
        else active
            MW->>MW: TenantContext (request attribute + holder)
            MW->>C: handle request
            C->>CM: connection() (lazy, first use)
            CM->>T: connect as tnt_<name> runtime user (DML only)
            CM->>CM: verify SELECT DATABASE() = expected name
            C-->>MW: response
            MW->>CM: release() (finally)
            MW->>MW: clear TenantContext (finally)
        end
    end
```

```mermaid
sequenceDiagram
    participant O as Onboarding app
    participant API as PUT /api/internal/v1/tenants/{uuid}
    participant DB as ecommerce core DB
    O->>API: tenant state + HMAC signature (key id, timestamp, nonce)
    API->>API: verify signature, ±300 s clock window, nonce unused
    API->>DB: upsert tenant + domains in one transaction (ignore older versions)
    API->>API: invalidate cache for old and new hosts
    API-->>O: 200 {applied | ignored_stale}
```

Key properties:
- **The DB name is never derived from the request host at runtime.** It is read only from the trusted registry.
- Browser-supplied tenant ids, DB names, `X-Tenant-*` and `X-Forwarded-Host` headers, and query or body values are all ignored. Cake `trustProxy` stays off.
- **Storefronts don't depend on the Onboarding app being up**, because ecommerce resolves from its own local copy.

## 2. Reuse from Phase 01

| Component | Reused for |
|---|---|
| `RequestIdMiddleware` / `RequestContext` | correlation; logs gain `tenant_uuid` |
| `ApiException`, `ErrorCode`, `AppExceptionRenderer` | new tenant/signature error codes, same envelope |
| `RedactingJsonFormatter` | already redacts `*password*`, `*secret*`, `*token*`; add `ciphertext`, `credentials` |
| `idempotency_keys` table | nonce replay protection for registry pushes (scope `registry.push`) |
| `HealthCheckService` | add a tenant DB check on tenant hosts |
| Two-account pattern (`ecom_app` / `ecom_migrator`) | same split per tenant: `<name>_app` (DML) and `<name>_mig` (DDL) |
| `config/Migrations/Tenant/` | first real use: tenant migration runner (set still empty) |
| Admin SPA, API client, state components | show the resolved store on the System Status page |

`HostHeaderMiddleware` (single-host check) is **replaced**. The new allow-list is platform hosts plus registry-known active domains, so host-header-injection protection stays.

## 3. Core DB schema (migrations in `config/Migrations`)

This is platform metadata about tenants, not tenant business data, so it belongs in the core DB.

### `tenants`
| Column | Type | Notes |
|---|---|---|
| id | BIGINT UNSIGNED PK | internal |
| uuid | VARCHAR(50) UNIQUE | Onboarding `tenants.uuid` (same width as source) |
| display_name | VARCHAR(150) NULL | shown in UI / error pages |
| status | VARCHAR(20) | normalized: `provisioning`, `active`, `suspended`, `terminated`, `error` |
| db_name | VARCHAR(64) UNIQUE | `tnt_<websitename>[_N]`, validated `^tnt_[a-z0-9_]{1,60}$` |
| db_host, db_port | VARCHAR(255), SMALLINT | |
| db_app_user | VARCHAR(32) | runtime, DML only |
| db_app_password_enc | TEXT | libsodium secretbox, `v1:` key-version prefix |
| db_migrator_user | VARCHAR(32) | DDL, used only by `tenant migrate` |
| db_migrator_password_enc | TEXT | encrypted |
| registry_version | BIGINT UNSIGNED | monotonic from Onboarding; older pushes ignored |
| synced_at | DATETIME | last accepted push |
| created, modified | DATETIME | |

### `tenant_domains`
| Column | Type | Notes |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| tenant_id | FK → tenants.id, ON DELETE RESTRICT | |
| host | VARCHAR(253) **UNIQUE globally** | normalized (lowercase, punycode, no port or trailing dot). Closes the Onboarding gap where `store_domains` is unique only per store. |
| domain_type | VARCHAR(20) | `platform_subdomain` or `custom` |
| is_primary | BOOL | |
| is_active | BOOL | inactive behaves like unknown |
| created, modified | DATETIME | |

Both migrations are reversible and tested with migrate → rollback → migrate. Tenant DBs get **no tables** in Phase 02; isolation is proven with `SELECT DATABASE()` and grants, not dummy tables.

## 4. Backend components

| Area | Files |
|---|---|
| Value objects | `src/Tenancy/TenantContext.php` (immutable: id, uuid, display name, status, host, DB name; **no credentials**), `TenantStatus.php` (enum + policy) |
| Context holder | `src/Tenancy/TenantContextHolder.php` (set/clear; used by logs and workers; cleared in `finally`) |
| Registry | `src/Tenancy/Registry/TenantRegistryInterface.php` with `findByHost()`, `findByUuid()`, `credentialsFor()`; `DatabaseTenantRegistry.php` (core DB + Table classes); `CachedTenantRegistry.php` (decorator) |
| Host handling | `src/Tenancy/HostNormalizer.php` (lowercase, strip port and trailing dot, IDN→punycode via intl, reject IPs, invalid labels and over-long hosts) |
| Resolution | `src/Middleware/TenantResolutionMiddleware.php` (replaces `HostHeaderMiddleware` in the queue), `src/Tenancy/TenantStatusPolicy.php` |
| Connections | `src/Tenancy/TenantConnectionManager.php`: lazy connect with runtime creds as connection `tenant`, 3 s timeout, verifies `SELECT DATABASE()`, `release()` drops and disconnects. `src/Model/Table/TenantAwareTable.php`: base class for future tenant tables, default connection `tenant`. |
| Secrets | `src/Tenancy/CredentialCipher.php` (sodium secretbox, versioned key from `TENANT_CREDENTIALS_KEY`; plaintext only in memory, never logged; `#[SensitiveParameter]`) |
| Workers/CLI | `src/Tenancy/TenantScope.php`: `run(string $tenantUuid, callable $fn)` loads the tenant from the registry, sets context and connection, and clears both in `finally`. Jobs carry only the tenant uuid. |
| Registry push | `src/Controller/Api/Internal/V1/TenantsController.php` (thin) → `src/Tenancy/Registry/TenantRegistryWriter.php` (validation, transaction, version check, global host-uniqueness check, cache invalidation); `src/Middleware/RequestSignatureMiddleware.php` (HMAC-SHA256 over `method\npath\ntimestamp\nnonce\nsha256(body)`, key id → secret from `REGISTRY_PUSH_KEYS`, ±300 s, nonce stored in `idempotency_keys`) |
| Naming | `src/Tenancy/TenantDatabaseNamer.php`: reference implementation of the `tnt_<websitename>` rule using the Public Suffix List, plus `_N` suffix on collision. Used by the dev command, and it is the specification for the Onboarding change. |
| Console | `bin/cake tenant provision-dev <host> [--name]` (**dev/test only**, refuses otherwise): creates the DB and both users with admin creds from env, then registers the tenant locally. `bin/cake tenant migrate [--tenant uuid / --all]`: runs `config/Migrations/Tenant` with each tenant's migrator creds. `bin/cake tenant list`: no secrets shown. |
| Errors | new codes: `TENANT_NOT_FOUND` (404), `TENANT_UNAVAILABLE` (503), `TENANT_SUSPENDED` (503), `INVALID_SIGNATURE` (401). Pushes with an older `registry_version` → 200 `ignored_stale`; a host owned by another tenant → 409 `CONFLICT`. |
| Logs | `tenant_uuid` added to every record while a context is set; never DB name + credentials together, never ciphertext |

### Status policy (normalized; the Onboarding mapping goes in the contract)
| Status | Storefront & admin (HTML) | API |
|---|---|---|
| active | serve | serve |
| provisioning, error | 503 "store is being set up / temporarily unavailable", `Retry-After: 300` | 503 `TENANT_UNAVAILABLE` |
| suspended | 503 "temporarily unavailable" (P2-D4) | 503 `TENANT_SUSPENDED` |
| terminated, unknown host, inactive domain | 404 generic (doesn't reveal whether a store ever existed) | 404 `TENANT_NOT_FOUND` |

### Caching and registry outage
- Cache config `tenant_registry` (file engine now; Redis when there is more than one web server).
- Positive TTL 60 s. Negative (unknown host) TTL 30 s, which protects the DB from random-host floods.
- Cached values hold the record with credentials **still encrypted**.
- **Invalidation:** each accepted push deletes the keys for all old and new hosts of that tenant, so status changes such as suspension apply immediately on this server.
- **Onboarding down:** no effect on storefronts. Pushes are retried by Onboarding (idempotent by version and nonce).
- **Core DB down:** serve the last cached record for **up to 10 minutes** (stale-if-error), then fail closed with 503. Unknown hosts are never served from stale data.

## 5. APIs

| Method | Path | Host | Auth | Purpose |
|---|---|---|---|---|
| PUT | `/api/internal/v1/tenants/{uuid}` | platform host only | HMAC signature | Upsert tenant state, DB info and domains |
| GET | `/api/v1/tenant` | tenant hosts | public (Phase 02) | `{display_name, status, primary_host}`, no DB details |
| GET | `/api/v1/health/live` | any | public | unchanged |
| GET | `/api/v1/health/ready` | any | public | on tenant hosts also checks `tenant_database` |

Request and response examples go in `docs/API_STANDARDS.md` and the new `docs/REGISTRY_CONTRACT.md`.

## 6. Frontend

- **Tenant state pages** (server-rendered, Bootstrap, accessible, `noindex`): "Store not found" (404), "Store is being set up" (503), and "Store temporarily unavailable" (503). They show no tenant data except the display name on 503, which comes from a known tenant.
- **System Status screen:** adds a "Store" card with display name, status and host from `GET /api/v1/tenant`, plus the tenant database check. This lets you see visually that `alpha` and `beta` are different stores. Loading, error and empty states reuse the shared components.
- `/admin` on the platform host returns 404 because there is no tenant there.

## 7. Configuration and local setup

| Env var | Purpose |
|---|---|
| `TENANCY_PLATFORM_HOSTS` | comma-separated platform hosts, e.g. `shopify.local` |
| `TENANCY_PLATFORM_BASE_DOMAIN` | base for platform subdomains, e.g. `shopify.local`, so `alpha.shopify.local` gives websitename `alpha` |
| `TENANT_CREDENTIALS_KEY` | 32-byte key, base64 (generated into the local `.env`) |
| `REGISTRY_PUSH_KEYS` | `keyid:secret[,keyid:secret]` for rotation |
| `DEV_DB_ADMIN_USER` / `DEV_DB_ADMIN_PASSWORD` | provisioning in dev only; the command refuses outside development/test |

- Local tenants: `alpha.shopify.local` → `tnt_alpha` and `beta.shopify.local` → `tnt_beta`.
  - Apache vhost gets `ServerAlias *.shopify.local`.
  - The Windows hosts file needs **explicit** entries (no wildcards), which is an admin step for you.
- Test tenants: `tnt_testalpha` and `tnt_testbeta`, each with its own restricted users, created by a setup script in dev and CI.

## 8. Tests (acceptance mapping)

| Acceptance criterion | Tests |
|---|---|
| Two tenants resolve to different DBs | API: `alpha` host → tenant connection reports `tnt_testalpha`; `beta` → `tnt_testbeta` |
| Unknown domains rejected | unknown host → 404 JSON and HTML; **no tenant connection opened**; negative cache used |
| Suspended policy | suspended → 503 `TENANT_SUSPENDED` on API and admin; provisioning/error → 503 `TENANT_UNAVAILABLE`; terminated → 404 |
| No cross-tenant leakage | alpha → beta → alpha in one process with context and connection checked after each; exception mid-request still clears; `TenantScope` sequential runs and exceptions; **grant test**: alpha's runtime user is denied on `tnt_testbeta` and denied DDL on its own DB |
| Header/body spoofing ignored | `X-Tenant-Id`, `X-Forwarded-Host: beta…`, `?tenant=`, body `db_name` on an alpha host → still alpha |
| Registry outage safe | core DB unreachable: cached tenant served ≤ 10 min, then 503; unknown host → 503, never stale |
| No secrets in logs/responses | capture logs during connection failure and push errors → no passwords or ciphertext; every tenant API response checked for absence of `db_*` |
| Registry push | valid → applied; bad signature, expired timestamp or unknown key → 401; replayed nonce → 401; stale version → ignored; host owned by another tenant → 409; pushed via a tenant host → 404; suspension takes effect on the next request (cache invalidated) |
| Encryption | stored ≠ plaintext; round-trip; wrong key or tampered ciphertext → safe failure without leaking |
| Naming | `www.mystore.com` → `tnt_mystore`, `mystore.co.in` → `tnt_mystore`, `My-Store.COM` → `tnt_my_store`, `alpha.shopify.local` → `tnt_alpha`, clash → `_2`/`_3`, IDN, length limits (DB ≤ 64, users ≤ 32), invalid hosts rejected |
| Regression | all Phase 01 tests; health on the platform host |
| Frontend | Store card: loading, ok, error, no tenant; build |

CI gets the test-tenant setup step and keeps migrate → rollback → migrate for the new core migrations.

## 9. Documentation

- `TENANT_ARCHITECTURE.md`: R1–R6 resolved, diagrams, status policy, outage behaviour
- new `REGISTRY_CONTRACT.md`: push API, signature scheme, payload, status mapping from Onboarding codes 1–8, naming rule. This is what the Onboarding app must implement.
- Updates to `DATABASE_DESIGN.md`, `DATABASE_RELATIONSHIPS.md`, `API_STANDARDS.md`, `SECURITY.md`, `DEPLOYMENT.md` and `TESTING_STRATEGY.md`
- `PHASE_02_RECORD.md` and the tracker

## 10. New dependencies (approval)

| Package | Why |
|---|---|
| `jeremykendall/php-domain-parser` (^6) + bundled Public Suffix List snapshot | correct websitename for multi-part TLDs (`.co.in`, `.co.uk`); the snapshot is refreshed by a documented command |
| none for crypto | PHP `sodium` (enabled in Phase 01) |

## 11. Risks and assumptions

| # | Risk / assumption | Mitigation |
|---|---|---|
| A1 | **Production onboarding is blocked until the Onboarding app implements the contract** (P2-D3): `tnt_` naming, user split and signed push | Contract doc plus the reference namer; dev command for local tenants; separate task when you approve it |
| A2 | Onboarding status codes are inconsistent (5/6 = "live" vs "suspended") | The contract defines an explicit normalized status in the payload; ecommerce doesn't interpret codes 1–8 |
| A3 | websitename comes from the domain the store is **created with** (platform subdomain or custom); later domain changes don't rename the DB | Documented; DB name stored and immutable |
| A4 | Cake `ConnectionManager` is a static registry, so long-running workers could leak a connection | `release()` in `finally`; `TenantScope`; dedicated leakage tests |
| A5 | File cache is per server, so invalidation is local | OK for the single VM; Redis required before running more than one web server (documented) |
| A6 | `TENANT_CREDENTIALS_KEY` loss = all tenant credentials unreadable | Key in a secrets manager; versioned prefix for rotation; documented re-encrypt command (later) |
| A7 | Windows hosts can't do wildcards | Explicit entries for `alpha`/`beta`; a local DNS is optional |
| A8 | `GET /api/v1/tenant` is public in Phase 02 | Exposes only display name, status and host; revisited in Phase 03 |

## 12. Smaller defaults I'll use unless you object

- cache TTL 60 s; negative cache 30 s; stale-if-error 10 min
- signature window ±300 s
- runtime user `<db_name truncated>_app` and migrator user `<db_name truncated>_mig` (≤ 32 chars, uniqueness checked)
- terminated tenants return 404
- `Retry-After: 300` on 503

## 13. Implementation order (after approval)

1. config/env and cipher
2. core migrations (`tenants`, `tenant_domains`) with migrate/rollback
3. registry (DB + cache) and host normalizer
4. namer and PSL
5. connection manager and `TenantScope`
6. resolution middleware, status policy, error pages and codes
7. signature middleware and push API
8. dev provisioning command and tenant migrate command; local `alpha`/`beta`; test tenants
9. `GET /api/v1/tenant` and System Status card
10. isolation and security tests; CI update
11. docs, contract, record, tracker
12. **Onboarding app (`../onboardai-cake`, added 2026-12-03):** implement the registry contract there (`tnt_` naming, `_app`/`_mig` user split, signed push). Files backed up before changes; logged file-by-file.

Each step is logged in `PHASE_02_IMPLEMENTATION_LOG.md`.

## 14. Explicitly not in Phase 02

- authentication/authorization and admin login (03)
- store settings (04)
- any tenant business tables
- ~~changes to the Onboarding app (separate task)~~ moved into scope as step 12 (user, 2026-12-03)
- Redis
- production GCP provisioning
