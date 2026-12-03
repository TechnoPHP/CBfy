# Tenant Registry Contract (Onboarding → Ecommerce)

Status: **Implemented on the ecommerce side (Phase 02).** This is the specification the SaaS Onboarding app (`onboardai-cake`) must follow to create tenant databases and tell the ecommerce app about tenants.

Contents:
1. Responsibilities
2. Tenant database naming
3. Database accounts and grants
4. The push API
5. Request signing
6. Payload
7. Responses and retries
8. Status values and the mapping from Onboarding codes
9. Keys, rotation and environments
10. Checklist for the Onboarding implementation
11. Tenant setup (schema) API

---

## 1. Responsibilities

| Onboarding app (owner of tenant lifecycle) | Ecommerce app (consumer) |
|---|---|
| Decides the database name once, when the tenant is created (§2) | Never derives a database name from a request host |
| Creates the tenant database and **two** accounts (§3) | Connects at runtime only with the DML account; migrations use the DDL account |
| Sends every state change to the ecommerce app as a **signed push** (§4–6) | Verifies signature, applies the change to its own encrypted copy of the registry |
| Owns host ↔ tenant assignments; a host belongs to at most one tenant | Refuses a host already owned by another tenant (409) |
| Retries pushes until it gets a 2xx (idempotent) | Ignores pushes older than what it already has |

The ecommerce app keeps its own copy, so storefronts keep working while the Onboarding app is down.

## 2. Tenant database naming

`tnt_<websitename>[_N]` (user decision, 2026-12-02)

1. Take the store's **first** domain (the one it is created with: platform subdomain or custom domain).
2. websitename:
   - platform subdomain `<label>.<platform base domain>` → `<label>` (`alpha.shopify.local` → `alpha`);
   - otherwise the registrable label **without the public suffix**, using the Public Suffix List (ICANN and private sections): `www.mystore.com` → `mystore`, `mystore.co.in` → `mystore`, `shop.mystore.co.uk` → `mystore`, `mystore.github.io` → `mystore`.
3. Lowercase; IDN → punycode; every run of characters outside `[a-z0-9]` → `_`; trim `_`. (`My-Store.COM` → `my_store`.)
4. Prefix `tnt_`; at most 64 characters total.
5. If the name is already used (any registered tenant **or** an existing database on the server), append `_2`, `_3`, … (truncating the websitename so the result stays ≤ 64).
6. The name is **fixed forever**. Later domain changes never rename the database.

Valid names match `^tnt_[a-z0-9_]{1,60}$`. Reference implementation: `src/Tenancy/TenantDatabaseNamer.php` (+ tests `tests/TestCase/Tenancy/TenantDatabaseNamerTest.php`).

## 3. Database accounts and grants

Two accounts per tenant database, each ≤ 32 characters, matching `^[a-z0-9_]{1,32}$`:

| Account | Name | Grants (on that tenant database only) |
|---|---|---|
| Runtime | `<db_name>_app` | `SELECT, INSERT, UPDATE, DELETE` |
| Migration | `<db_name>_mig` | `SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES, CREATE VIEW, SHOW VIEW, LOCK TABLES` |

- If `<db_name>` is longer than 28 characters: use its first 23 characters + `_` + the first 4 hex characters of `sha256(db_name)`, then `_app` / `_mig`.
- **Escape `_` in GRANT database names** (`GRANT … ON \`tnt\_my\_store\`.*`). In MySQL grants `_` is a wildcard; unescaped, a grant on `tnt_my_store` also matches `tnt_myXstore`.
- No `GRANT OPTION`, no global privileges, no `ALL PRIVILEGES`.
- Passwords: ≥ 16 characters (recommend 48 hex characters from a CSPRNG), different for each account.
- Schema comes only from the ecommerce app's tenant migrations (`config/Migrations/Tenant`), run by `bin/cake tenant migrate`. Do not clone a template database.

## 4. The push API

```
PUT https://<platform host>/api/internal/v1/tenants/{uuid}
Content-Type: application/json
X-Signature-Key-Id: <key id>
X-Signature-Timestamp: <unix seconds>
X-Signature-Nonce: <16-64 chars [A-Za-z0-9_-], unique per request>
X-Signature: <hex HMAC-SHA256>
```

- `{uuid}` = Onboarding `tenants.uuid` (`[A-Za-z0-9-]{1,50}`).
- Only on a **platform host** (`TENANCY_PLATFORM_HOSTS`). On a store host the path is 404.
- HTTPS only outside local development.
- Send the full current state every time (it is an upsert, not a patch), except that the `database` block may be omitted on updates (see §6).

## 5. Request signing

```
canonical = METHOD + "\n" + PATH[?QUERY] + "\n" + TIMESTAMP + "\n" + NONCE + "\n" + hex(sha256(raw body bytes))
signature = hex(HMAC-SHA256(secret, canonical))
```

- `METHOD` uppercase (`PUT`); `PATH` exactly as requested (`/api/internal/v1/tenants/<uuid>`), plus `?query` if present.
- Sign the **exact bytes** you send. Do not re-encode the JSON after signing.
- Timestamp must be within **±300 seconds** of the ecommerce server clock (keep NTP on).
- Each nonce can be used once (stored for 10 minutes). A retry must use a **new** nonce and timestamp and a new signature.
- Every signature failure returns the same `401 INVALID_SIGNATURE`; the reason is logged server-side only.

PHP example:

```php
$body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
$path = '/api/internal/v1/tenants/' . $uuid;
$ts = (string)time();
$nonce = bin2hex(random_bytes(16));
$canonical = "PUT\n{$path}\n{$ts}\n{$nonce}\n" . hash('sha256', $body);
$headers = [
    'Content-Type' => 'application/json',
    'X-Signature-Key-Id' => $keyId,
    'X-Signature-Timestamp' => $ts,
    'X-Signature-Nonce' => $nonce,
    'X-Signature' => hash_hmac('sha256', $canonical, $secret),
];
```

## 6. Payload

```json
{
  "registry_version": 1733212800123,
  "display_name": "My Store",
  "status": "active",
  "database": {
    "name": "tnt_mystore",
    "host": "10.0.0.5",
    "port": 3306,
    "app_user": "tnt_mystore_app",
    "app_password": "…",
    "migrator_user": "tnt_mystore_mig",
    "migrator_password": "…"
  },
  "domains": [
    { "host": "mystore.shopify.local", "type": "platform_subdomain", "primary": false, "active": true },
    { "host": "www.mystore.com", "type": "custom", "primary": true, "active": true }
  ]
}
```

| Field | Rules |
|---|---|
| `registry_version` | Integer ≥ 1, **strictly increasing** per tenant (e.g. a counter column, or unix milliseconds of the change). A push with a version ≤ the stored one is acknowledged and ignored. |
| `display_name` | ≤ 150 chars or null. Shown on the store's "unavailable" pages. |
| `status` | One of `provisioning`, `active`, `suspended`, `terminated`, `error` (§8). |
| `database` | **Required on the first push.** On later pushes optional; if present: `name` must equal the stored name (else 409); `host`, `port`, users may change; a password is required when its user changes and optional otherwise (send it to rotate). |
| `domains` | 1–50 entries; `host` is normalised (lowercase, punycode, no port/trailing dot); `type` ∈ `platform_subdomain`, `custom`; exactly one `primary: true`; `active` defaults to true. The list **replaces** the stored list. A platform host can never be a store domain. |

The ecommerce app encrypts both passwords before storing them (libsodium secretbox, key `TENANT_CREDENTIALS_KEY`) and never returns them.

## 7. Responses and retries

| HTTP | Body (`data` or `error.code`) | Onboarding should |
|---|---|---|
| 200 | `{"result":"applied","registry_version":N}` | mark synced |
| 200 | `{"result":"ignored_stale","registry_version":M}` | mark synced (ecommerce already has newer data) |
| 401 | `INVALID_SIGNATURE` | fix clock/key; retry with new nonce |
| 404 | `NOT_FOUND` | wrong host (not a platform host) |
| 409 | `CONFLICT` (`details.hosts` lists hosts owned by another tenant, or db name conflict) | do not retry blindly; fix data |
| 422 | `VALIDATION_FAILED` (`details.fields`) | do not retry blindly; fix data |
| 5xx / network | — | retry with backoff (e.g. 10 s, 1 min, 5 min, 30 min …), new nonce each time |

Pushes are idempotent by `registry_version`, so retrying is always safe.

## 8. Status values and the mapping from Onboarding codes

Ecommerce statuses and their effect (`src/Tenancy/TenantStatusPolicy.php`):

| Status | Storefront + admin | API |
|---|---|---|
| `provisioning` | 503 "store is being set up" | 503 `TENANT_UNAVAILABLE` |
| `active` | served | served |
| `suspended` | 503 "temporarily unavailable" | 503 `TENANT_SUSPENDED` |
| `terminated` | 404 "store not found" | 404 `TENANT_NOT_FOUND` |
| `error` | 503 "temporarily unavailable" | 503 `TENANT_UNAVAILABLE` |

The Onboarding app sends one of these strings explicitly. Its own numeric codes are **not** interpreted by ecommerce, because they are inconsistent today (the schema doc says 5 = Live DNS, 6 = Live; `TenantStoreImportService` treats 5/6 as suspended; there is no explicit "suspended" code). The Onboarding implementation (user decision P2-D6) derives the status from its **Store** record, in this order:

| Onboarding Store | Sent status |
|---|---|
| `is_deleted` or `status` ∈ canceled/cancelled/deleted/terminated | `terminated` |
| `status = suspended` | `suspended` |
| `status`, `db_status` or `deploy_status` ∈ failed/error | `error` |
| `status = active` and `db_status = active` | `active` |
| anything else | `provisioning` |

Implemented in `onboardai-cake/src/Service/Registry/RegistryPayloadBuilder.php`.

## 9. Keys, rotation and environments

- `REGISTRY_PUSH_KEYS="keyid:secret[,keyid:secret]"` on the ecommerce side; each secret ≥ 32 characters (64 hex recommended). The Onboarding app holds **one** key id + secret per ecommerce environment.
- Rotation: add the new key to ecommerce (both keys valid) → switch Onboarding to the new key → remove the old key.
- Separate keys per environment (dev / staging / production). Never commit them.

## 10. Checklist for the Onboarding implementation
11. Tenant setup (schema) API

- [ ] Name databases with §2 (reuse the PSL; check registry **and** server for clashes).
- [ ] Create `_app` (DML) and `_mig` (DDL) accounts per §3; no `GRANT ALL`; escape `_` in GRANT.
- [ ] Keep a monotonic `registry_version` per tenant.
- [ ] Push the full state after every change (create, domain change, status change, credential rotation) with §5 signing.
- [ ] Retry on 5xx/network with backoff; never reuse a nonce.
- [ ] Map internal status codes to §8 values explicitly.
- [ ] Never log the payload passwords or the signing secret.

## 11. Tenant setup (schema) API

Added 2026-12-03 as the local replacement for Onboarding's external "tenant-setup service" (user decision: the external `api.b3c2.com` service is not used).

```
POST https://<platform host>/api/internal/v1/tenants/{uuid}/setup
(same signing headers as §5; body "{}")
```

- The tenant must already be registered by a push (§4), otherwise 404.
- Runs the ecommerce tenant migrations (`config/Migrations/Tenant`) on the tenant database with the tenant's **migration** account. Idempotent.
- 200 `{"data":{"result":"migrated"}}` · 401 `INVALID_SIGNATURE` · 404 · 503 (migration failure; retry).
- No owner data (name, email, password hash) is sent or stored; store-admin accounts are created in Phase 03.

Onboarding flow when `Ecommerce.registry` is configured (`TenantDBCloneService::setupViaEcommerce()`): synchronous push → setup → the same completion steps as the old setup-service callback (`db_status=active`, tenant status 3, CDN template copy, DNS / local hosts entry). The owner-credential sync to the external service is skipped in this mode.