# Tenant Architecture

Status: **Implemented in Phase 02** (tenant resolution, tenant DB connection manager, signed registry push). Contract with the Onboarding app: [REGISTRY_CONTRACT.md](REGISTRY_CONTRACT.md).

## 1. Rules (master §4) and how they are met

| Rule | Implementation |
|---|---|
| One database per tenant | `tnt_<websitename>[_N]` per store (§4). The core DB holds only platform metadata (`tenants`, `tenant_domains`, `idempotency_keys`). |
| Tenant resolved from the validated host via a trusted registry | `TenantResolutionMiddleware` reads only the raw `Host` header, normalises it (`HostNormalizer`) and looks it up in the local registry copy. `X-Forwarded-Host`, `X-Tenant-*`, query and body values are ignored; Cake `trustProxy` stays off. |
| Restricted runtime credentials | Each tenant has `<db>_app` (DML only) for requests and `<db>_mig` (DDL) used only by `bin/cake tenant migrate`. |
| Credentials never reach React, logs or responses | Stored encrypted (`CredentialCipher`, libsodium); decrypted lazily in memory at first DB use; `TenantContext` has no credentials; logs carry `tenant_uuid` only. |
| No leakage between requests/workers | Context + connection are set in one place and **always** cleared in `finally` (middleware and `TenantScope`); the Table locator is cleared on release; tests run alpha → beta → alpha in one process. |
| Jobs carry a trusted tenant reference | Jobs carry the tenant **uuid** only; `TenantScope::run($uuid, fn)` re-resolves it through the registry. |
| Status policy | `TenantStatusPolicy` (§5). |
| Platform subdomains and custom domains | Both are rows in `tenant_domains` (`domain_type`), host globally unique. |

## 2. Request flow

```mermaid
sequenceDiagram
    participant B as Browser
    participant MW as TenantResolutionMiddleware
    participant R as CachedTenantRegistry → core DB
    participant CM as TenantConnectionManager
    participant C as Controller / service
    participant T as tnt_<name>
    B->>MW: GET https://mystore.com/admin
    MW->>MW: normalise Host (lowercase, no port, punycode, validate) — invalid → 400
    alt platform host (TENANCY_PLATFORM_HOSTS)
        MW->>C: no tenant (health, internal API; tenant-only routes → 404)
    else store host
        MW->>R: findByHost(host)
        R-->>MW: TenantRecord (credentials encrypted) | null
        alt unknown host / inactive domain / terminated
            MW-->>B: 404 "Store not found" / TENANT_NOT_FOUND
        else provisioning, error, suspended
            MW-->>B: 503 + Retry-After (state page / TENANT_UNAVAILABLE / TENANT_SUSPENDED)
        else active
            MW->>MW: TenantContextHolder::set, TenantConnectionManager::activate (lazy)
            MW->>C: handle request
            C->>CM: connection() — first use only
            CM->>T: connect as <db>_app; verify SELECT DATABASE() = expected
            C-->>MW: response
            MW->>CM: release() in finally (disconnect, drop config, clear Table locator)
            MW->>MW: TenantContextHolder::clear() in finally
        end
    end
```

Registry updates arrive as signed pushes (`PUT /api/internal/v1/tenants/{uuid}`, platform host only), see [REGISTRY_CONTRACT.md](REGISTRY_CONTRACT.md).

## 3. Components

| Component | File |
|---|---|
| Host normalisation | `src/Tenancy/HostNormalizer.php` |
| Registry (read) | `src/Tenancy/Registry/{TenantRegistryInterface, DatabaseTenantRegistry, CachedTenantRegistry, TenantRecord}.php` |
| Registry (write) | `src/Tenancy/Registry/TenantRegistryWriter.php` (push API and `tenant provision-dev`) |
| Context | `src/Tenancy/{TenantContext, TenantContextHolder, TenantStatus}.php` |
| Connections | `src/Tenancy/{TenantConnectionManager, TenantDbCredentials}.php`, base table `src/Model/Table/TenantAwareTable.php` |
| Workers / CLI | `src/Tenancy/TenantScope.php` |
| Policy + errors | `src/Tenancy/TenantStatusPolicy.php`, `src/Tenancy/Exception/*` |
| Secrets | `src/Tenancy/CredentialCipher.php` |
| Naming | `src/Tenancy/TenantDatabaseNamer.php` (+ PSL snapshot `resources/psl/public_suffix_list.dat`) |
| Middleware | `src/Middleware/{TenantResolutionMiddleware, RequestSignatureMiddleware, PlatformHostOnlyMiddleware}.php` |
| Dev provisioning | `src/Tenancy/Provisioning/DevTenantProvisioner.php` (dev/test only) |
| Commands | `bin/cake tenant provision-dev <host>`, `tenant migrate --tenant <uuid>/--all`, `tenant list` |

## 4. Database naming

`tnt_<websitename>[_N]`, decided once by the Onboarding app when the store is created, stored in the registry and never renamed. Examples: `www.mystore.com` → `tnt_mystore`; `mystore.co.in` → `tnt_mystore`; `mystore.in` when `tnt_mystore` exists → `tnt_mystore_2`; `alpha.shopify.local` → `tnt_alpha`. Full rule: [REGISTRY_CONTRACT.md §2](REGISTRY_CONTRACT.md#2-tenant-database-naming).

## 5. Status policy

| Status | Storefront + admin (HTML) | API |
|---|---|---|
| active | served | served |
| provisioning | 503 "store is being set up", `Retry-After: 300` | 503 `TENANT_UNAVAILABLE` |
| error | 503 "temporarily unavailable", `Retry-After: 300` | 503 `TENANT_UNAVAILABLE` |
| suspended | 503 "temporarily unavailable", `Retry-After: 300` (P2-D4: everything blocked) | 503 `TENANT_SUSPENDED` |
| terminated, unknown host, inactive domain | 404 "store not found" (does not reveal whether a store existed) | 404 `TENANT_NOT_FOUND` |

State pages (`templates/TenantState/*`) are self-contained (no JS or external assets), `noindex`, and show only the display name of a known store.

## 6. Caching and outage behaviour

| Situation | Behaviour |
|---|---|
| Known host | cached 60 s (cache `tenant_registry`, credentials still encrypted) |
| Unknown host | negative-cached 30 s (protects the DB from random-host floods) |
| Accepted push | cache entries for all old and new hosts + the uuid deleted immediately (on this server) |
| Onboarding app down | no effect on storefronts (ecommerce reads its own copy); Onboarding retries pushes |
| Core DB down | last cached record served for up to **10 minutes** (stale-if-error), then 503; unknown hosts get 503, never stale data |
| Tenant DB down / bad credentials | 503 `TENANT_UNAVAILABLE`; logged with tenant uuid + error code only |

The file cache is per server. **Before running more than one web server, switch `tenant_registry` to Redis** (set `CACHE_TENANT_REGISTRY_URL`), otherwise a push invalidates only the server that received it (others catch up within 60 s).

## 7. Decisions R1–R6 (raised in Phase 01) — resolved

| # | Issue | Resolution |
|---|---|---|
| R1 | Onboarding grants `ALL` to one tenant user | Two accounts per tenant (`_app` DML, `_mig` DDL); contract §3 |
| R2 | DB name `<slug>_db` | `tnt_<websitename>[_N]` (user decision P2-D1) |
| R3 | Template clone / external setup service | Tenant schema only from `config/Migrations/Tenant` via `bin/cake tenant migrate` |
| R4 | DB password in Redis/registry in plaintext | Encrypted at rest in the ecommerce registry; only ciphertext is cached |
| R5 | Unauthenticated internal APIs | HMAC-signed push with timestamp window and single-use nonce |
| R6 | Single-host `HostHeaderMiddleware` | Replaced by `TenantResolutionMiddleware` (platform hosts + active registry domains) |

## 8. Known limits

- Static `ConnectionManager`: one tenant per process at a time (enforced; nesting refused). Concurrency comes from processes/workers, not threads.
- `cacheMetadata` is off for the `tenant` connection (schema cache is keyed by connection name, shared by all tenants). Revisit when tenant tables exist.
- `GET /api/v1/tenant` stays public after Phase 03 (exposes only name, status, hosts; the storefront needs it).
- Phase 03: each store's database holds its own store admins, customers, sessions, tokens and audit log, so authentication is isolated per store by construction; sessions are additionally bound to the store uuid ([AUTH_ARCHITECTURE.md](AUTH_ARCHITECTURE.md)).
- Nonce cleanup is opportunistic (each accepted push deletes up to 100 expired nonces).
