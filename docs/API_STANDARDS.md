# API Standards

Status: **Implemented in Phase 01** for envelope, errors, versioning, request ids and health. Auth, pagination, rate limiting and idempotency headers are **Planned** (noted per section).

## 1. Versioning

- Base path `/api/v{major}`. Current: `/api/v1`. Controllers: `src/Controller/Api/V{n}/`.
- Additive changes (new fields, new endpoints) stay in the same version. Breaking changes (removed/renamed fields, changed semantics) require a new version; the old one keeps working until it's formally retired.
- Clients must ignore unknown fields.

## 2. Request conventions

- JSON bodies (`Content-Type: application/json`), UTF-8. Field names `snake_case`.
- Dates/times: ISO-8601 with offset, stored and returned in UTC.
- Money (Planned, Phase 08+): integer minor units + ISO-4217 currency; never floats.
- **Never** accept tenant id, database name or connection info from the client. Tenant comes from the validated host (Phase 02).
- `X-Request-Id` (optional): `[A-Za-z0-9._-]{8,64}`; otherwise the server generates one.

## 3. Success envelope

```json
{
  "data": { "status": "ok" },
  "meta": { "request_id": "f8f9411f6afa26ba492da6f9c29edcbf" }
}
```

Lists (Planned): `data` is an array; `meta.pagination = { "page", "per_page", "total", "total_pages" }`.

## 4. Error envelope

```json
{
  "error": {
    "code": "VALIDATION_FAILED",
    "message": "The submitted data is invalid.",
    "details": { "fields": { "email": { "email": "Invalid email" } } },
    "request_id": "e007937cfe1df58a5dfc4dc451fa6644"
  }
}
```

- `code` is stable and machine-readable; clients branch on it, never on `message`.
- `message` is safe to show to users. 5xx messages are always generic.
- `details` is an object (possibly empty).
- `debug` (exception class, message, file, line) is added **only when DEBUG is on**.
- Responses carry `Cache-Control: no-store`, `X-Content-Type-Options: nosniff`, `X-Request-Id`.

### Error codes (`src/Error/ErrorCode.php`)

| HTTP | code | When |
|---|---|---|
| 400 | `BAD_REQUEST` | Malformed request |
| 401 | `UNAUTHENTICATED` | Missing/invalid credentials (Phase 03) |
| 403 | `FORBIDDEN` | Authenticated but not allowed |
| 404 | `NOT_FOUND` | Unknown route or resource |
| 405 | `METHOD_NOT_ALLOWED` | Wrong verb; `Allow` header lists valid ones |
| 409 | `CONFLICT` | State conflict (e.g. idempotency key reused with a different payload) |
| 422 | `VALIDATION_FAILED` | Input validation; `details.fields` holds field → rule → message |
| 429 | `RATE_LIMITED` | Rate limit hit (Planned) |
| other 4xx | `REQUEST_ERROR` | |
| 500 | `INTERNAL_ERROR` | Unexpected failure |
| 503 | `SERVICE_UNAVAILABLE` | Dependency down (readiness) |
| 404 | `TENANT_NOT_FOUND` | No active store at this host (unknown, inactive domain, terminated), or tenant-only endpoint on the platform host |
| 503 | `TENANT_UNAVAILABLE` | Store provisioning / in error / its database unreachable / registry down; `Retry-After: 300` |
| 503 | `TENANT_SUSPENDED` | Store suspended; `Retry-After: 300` |
| 401 | `INVALID_SIGNATURE` | Internal API: missing, invalid, expired or replayed HMAC signature |

Client-side only (frontend `ApiError`): `NETWORK_ERROR`, `INVALID_RESPONSE`.

## 5. Writing an endpoint

```php
// src/Controller/Api/V1/ThingsController.php
class ThingsController extends ApiController
{
    public function view(ThingService $things, string $id): Response
    {
        $this->request->allowMethod(['get']);
        $thing = $things->get($id);              // throws ApiException(NOT_FOUND) if missing
        return $this->respond($thing->toApi());   // never return raw entities
    }
}
```

Route it explicitly in `config/routes.php` inside the `Api/V1` prefix. Connect it without a method restriction and enforce the method with `allowMethod`, so a wrong verb gets a 405 instead of a 404.

## 6. Planned (later phases)

| Topic | Phase |
|---|---|
| Authentication (session for admin web, tokens for API), authorization policies | 03 |
| `Idempotency-Key` header for retryable POSTs (backed by `idempotency_keys` / tenant equivalent) | first consumer (02/13/15) |
| Rate limiting on sensitive endpoints | 03 |
| Pagination, filtering, sorting conventions | 04/07 |
| Webhook signature verification | 15/24 |
| OpenAPI description | when first non-health resource ships |

## 7. Endpoints (Phase 01)

| Method | Path | Auth | Response |
|---|---|---|---|
| GET/HEAD | `/api/v1/health/live` | none | 200 `{"data":{"status":"ok"}}` |
| GET/HEAD | `/api/v1/health/ready` | none | 200 `{"data":{"status":"ok","checks":[{"name":"database","status":"ok","duration_ms":2}]}}` · 503 `SERVICE_UNAVAILABLE` with the same report in `details` |

Health responses never include hosts, database names, usernames or error text.

## 8. Endpoints (Phase 02)

| Method | Path | Host | Auth | Response |
|---|---|---|---|---|
| GET/HEAD | `/api/v1/tenant` | store host | none (until Phase 03) | 200 `{"data":{"display_name":"Alpha Store","status":"active","host":"alpha.shopify.local","primary_host":"alpha.shopify.local"}}` · 404 `TENANT_NOT_FOUND` on the platform host |
| GET/HEAD | `/api/v1/health/ready` | any | none | on a store host the report also contains `tenant_database` |
| PUT | `/api/internal/v1/tenants/{uuid}` | platform host only (404 elsewhere) | HMAC signature | 200 `{"data":{"result":"applied"\|"ignored_stale","registry_version":N}}` · 401 `INVALID_SIGNATURE` · 409 `CONFLICT` · 422 `VALIDATION_FAILED`. Full spec: [REGISTRY_CONTRACT.md](REGISTRY_CONTRACT.md) |
| POST | `/api/internal/v1/tenants/{uuid}/setup` | platform host only | HMAC signature | runs tenant migrations with the tenant's migration account · 200 `{"data":{"result":"migrated"}}` · 404 unregistered · 503 failure ([REGISTRY_CONTRACT.md §11](REGISTRY_CONTRACT.md#11-tenant-setup-schema-api)) |

The tenant is always resolved from the `Host` header. Clients must never send tenant ids or database names; any such header, query or body value is ignored.
