# API Standards

Status: **Implemented in Phase 01** for envelope, errors, versioning, request ids and health; **Phase 03** added authentication (cookie sessions + CSRF), authorization, rate limiting and list pagination. Idempotency headers are **Planned**.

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

Lists (Implemented in Phase 03): `data` is an array; `meta.pagination = { "page", "per_page", "total", "total_pages" }`; query `?page=` (1-based) and `?per_page=` (1–100, default 20).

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
| 401 | `UNAUTHENTICATED` | No valid session for a protected route (Phase 03); the SPA sends the user to sign in |
| 403 | `FORBIDDEN` | Authenticated but not allowed |
| 404 | `NOT_FOUND` | Unknown route or resource |
| 405 | `METHOD_NOT_ALLOWED` | Wrong verb; `Allow` header lists valid ones |
| 409 | `CONFLICT` | State conflict (e.g. idempotency key reused with a different payload) |
| 422 | `VALIDATION_FAILED` | Input validation; `details.fields` holds field → rule → message |
| 429 | `RATE_LIMITED` | Too many attempts (Phase 03); `Retry-After` header and `details.retry_after` (seconds) |
| other 4xx | `REQUEST_ERROR` | |
| 500 | `INTERNAL_ERROR` | Unexpected failure |
| 503 | `SERVICE_UNAVAILABLE` | Dependency down (readiness) |
| 404 | `TENANT_NOT_FOUND` | No active store at this host (unknown, inactive domain, terminated), or tenant-only endpoint on the platform host |
| 503 | `TENANT_UNAVAILABLE` | Store provisioning / in error / its database unreachable / registry down; `Retry-After: 300` |
| 503 | `TENANT_SUSPENDED` | Store suspended; `Retry-After: 300` |
| 401 | `INVALID_SIGNATURE` | Internal API: missing, invalid, expired or replayed HMAC signature |
| 401 | `INVALID_CREDENTIALS` | Login failed: unknown email, wrong password, locked or disabled account (one message for all) |
| 403 | `EMAIL_NOT_VERIFIED` | Customer login with the right password before the email was confirmed |
| 400 | `INVALID_TOKEN` | Invitation / reset / verification link unknown, expired, already used, or for another purpose, realm or store |
| 403 | `CSRF_TOKEN_MISMATCH` | Unsafe request without a valid `X-CSRF-Token` header matching the `csrfToken` cookie |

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
| `Idempotency-Key` header for retryable POSTs (backed by `idempotency_keys` / tenant equivalent) | first consumer (02/13/15) |
| Filtering and sorting conventions | 04/07 |
| API tokens for POS / mobile | 21/24 |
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
| GET/HEAD | `/api/v1/tenant` | store host | none (stays public in Phase 03: name, status and hosts only) | 200 `{"data":{"display_name":"Alpha Store","status":"active","host":"alpha.shopify.local","primary_host":"alpha.shopify.local"}}` · 404 `TENANT_NOT_FOUND` on the platform host |
| GET/HEAD | `/api/v1/health/ready` | any | none | on a store host the report also contains `tenant_database` |
| PUT | `/api/internal/v1/tenants/{uuid}` | platform host only (404 elsewhere) | HMAC signature | 200 `{"data":{"result":"applied"\|"ignored_stale","registry_version":N}}` · 401 `INVALID_SIGNATURE` · 409 `CONFLICT` · 422 `VALIDATION_FAILED`. Full spec: [REGISTRY_CONTRACT.md](REGISTRY_CONTRACT.md) |
| POST | `/api/internal/v1/tenants/{uuid}/setup` | platform host only | HMAC signature | runs tenant migrations with the tenant's migration account · 200 `{"data":{"result":"migrated","owner":"invited"}}` (Phase 03: optional `owner` block) · 404 unregistered · 503 failure ([REGISTRY_CONTRACT.md §11](REGISTRY_CONTRACT.md#11-tenant-setup-schema-api)) |

The tenant is always resolved from the `Host` header. Clients must never send tenant ids or database names; any such header, query or body value is ignored.

## 9. Authentication (Phase 03)

Design: [AUTH_ARCHITECTURE.md](AUTH_ARCHITECTURE.md).

- **Sessions, not tokens**: store admins and customers sign in with email + password and get an HttpOnly session cookie (`STAFFSESSID` / `CUSTSESSID`). Clients send it automatically (`credentials: 'same-origin'`).
- **CSRF**: every POST/PUT/PATCH/DELETE under `/api/v1` needs `X-CSRF-Token` equal to the (decoded) `csrfToken` cookie; the admin page provides it in `<meta name="csrf-token">`. Login included.
- **Store hosts only**: `/api/v1/admin/*` and `/api/v1/customer/*` are 404 on the platform host.
- **Every route declares `_permission`** in `config/routes.php`: a permission code (403 `FORBIDDEN` without it), `authenticated` (401 without a session) or `public`. A route without it is denied, and a test fails.
- Public endpoints that could reveal whether an email exists (forgot password, register, resend verification) always answer **202** with the same message.

## 10. Endpoints (Phase 03)

**Store admins** — `/api/v1/admin` (store host; staff session only):

| Method | Path | `_permission` | Response |
|---|---|---|---|
| POST | `/auth/login` `{email, password}` | public | 200 `{"data":{"user":{uuid,email,name,realm,role{code,name},permissions[]}}}` + `STAFFSESSID` · 401 `INVALID_CREDENTIALS` · 429 |
| POST | `/auth/logout` | authenticated | 200 `{"data":{"signed_out":true}}`, cookie expired |
| GET | `/auth/me` | authenticated | 200 `{"data":{"user":{…}}}` |
| POST | `/auth/password/forgot` `{email}` | public | 202 (always) |
| POST | `/auth/password/reset` `{token, password}` | public | 200 · 400 `INVALID_TOKEN` · 422 |
| POST | `/auth/invitation/accept` `{token, password, name?}` | public | 200 `{"data":{"user":{…},"message":…}}` · 400 · 422 |
| POST | `/auth/password/change` `{current_password, password}` | `account.self` | 200 (other sessions signed out) · 422 |
| GET | `/staff?status=&role=&q=&page=&per_page=` | `staff.view` | 200 list + `meta.pagination` |
| POST | `/staff` `{email, name, role_code}` | `staff.manage` | 201 (invitation emailed) · 409 email taken · 422 |
| PATCH | `/staff/{uuid}` `{role_code?, status?}` | `staff.manage` | 200 · 403 self / Super Admin grant · 409 last Super Admin · 404 |
| POST | `/staff/{uuid}/resend-invitation` | `staff.manage` | 200 · 409 not invited |
| GET | `/roles` | `roles.view` | 200 roles: `code, name, description, is_system` (true only for Super Admin), `is_locked, staff_count, permissions[]` |
| GET | `/permissions` | `roles.view` | 200 permission catalog: `code, label, group, description, reserved` |
| POST | `/roles` `{name, description?, permissions[]}` | `roles.manage` | 201 new role · 422 empty/duplicate name, unknown or reserved permission |
| PATCH | `/roles/{code}` `{name?, description?, permissions?}` | `roles.manage` | 200 · 422 Super Admin locked, reserved permission · 404 |
| DELETE | `/roles/{code}` | `roles.manage` | 200 `{"data":{"deleted":"<code>"}}` · 409 role in use · 422 Super Admin |
| GET | `/audit-events?action=&actor_type=&page=&per_page=` | `audit.view` | 200 list, newest first |

`staff.*`, `roles.*` and `audit.view` belong to the **Super Admin (Owner)** role only.

**Customers** — `/api/v1/customer` (store host; customer session only):

| Method | Path | `_permission` | Response |
|---|---|---|---|
| POST | `/auth/register` `{email, password, first_name, last_name?}` | public | 202 (always; verification email for new accounts) · 422 · 429 |
| POST | `/auth/verify-email` `{token}` | public | 200 · 400 `INVALID_TOKEN` |
| POST | `/auth/resend-verification` `{email}` | public | 202 (always) |
| POST | `/auth/login` `{email, password}` | public | 200 `{"data":{"customer":{…}}}` + `CUSTSESSID` · 401 · 403 `EMAIL_NOT_VERIFIED` · 429 |
| POST | `/auth/logout` | authenticated | 200 |
| GET | `/auth/me` | authenticated | 200 |
| POST | `/auth/password/forgot`, `/auth/password/reset` | public | as for store admins |

**Platform super admin** — `/api/internal/v1/tenants/{uuid}/staff…` and `/roles` (platform host, HMAC + signed `X-Platform-Actor`): [REGISTRY_CONTRACT.md §12](REGISTRY_CONTRACT.md).

## 11. Endpoints (Phase 04) — store settings & integrations

Design: [STORE_SETTINGS.md](STORE_SETTINGS.md). Store host, `/api/v1/admin`, staff session + CSRF.

| Method | Path | `_permission` | Response |
|---|---|---|---|
| GET | `/dashboard` | authenticated | `{store: {name, host, storefront_status, currency, timezone}, checklist: [{key, label, done, link}]}` (items filtered by the admin's permissions) |
| GET | `/settings` | `settings.view` | `{values: {general, regional, storefront}, fields: {...}, options: {locales, timezones, currencies, countries, storefront_statuses}}` |
| PATCH | `/settings` | `settings.manage` | `{general?: {...}, regional?: {...}, storefront?: {...}}` → same as GET · 422 with field keys `group.key` (unknown keys refused) |
| GET | `/settings/history?page=&per_page=` | `settings.view` | settings / address / integration audit events, newest first, `meta.pagination` |
| GET / POST | `/settings/addresses` | view / manage | **Locations** (Addendum A). List · 201 `{id, label, type: registered\|store\|warehouse\|pickup\|other, line1, line2, city, region, postal_code, country_code, phone, email, latitude, longitude, opening_hours: {days: {mon: {open, close}\|null, …}, note}\|null, is_primary, show_in_footer, show_in_locator, pickup_available, is_active}` |
| PATCH / DELETE | `/settings/addresses/{id}` | `settings.manage` | 200 · 422 (e.g. un-setting the primary, an inactive primary, invalid hours or coordinates; keys `opening_hours.<day>`) · 404 |
| GET | `/integrations` | `integrations.view` | every integration (as below) + `meta.upcoming` |
| GET | `/integrations/{code}` | `integrations.view` | `{code, label, description, testable, enabled, status, environment, settings, fields, secrets: {name: {label, configured}}, read_only, missing, last_test}` — **never secret values** |
| PUT | `/integrations/{code}` | `integrations.manage` | `{enabled?, settings?, secrets?}` (secrets write-only; empty = keep) · 422 (incomplete when enabling, unknown field/credential) · 503 when the server has no `TENANT_SETTINGS_KEY` |
| POST | `/integrations/{code}/test` | `integrations.manage` | `{recipient?}` → `{result: {ok, message}, integration}` · 409 not testable · 422 incomplete · 429 + `Retry-After` (5 / 10 min) |
| DELETE | `/integrations/{code}/credential` | `integrations.manage` | secrets removed, integration disabled |

`GET /api/v1/tenant` (public) also returns `storefront: {status: "open"|"maintenance", maintenance_message}` (message only in maintenance).

## 12. Endpoints (Phase 05): storefront design

Design: [STOREFRONT_DESIGN.md](STOREFRONT_DESIGN.md). Store host, `/api/v1/admin`, staff session + CSRF.

| Method | Path | `_permission` | Request → response |
|---|---|---|---|
| GET | `/design` | `design.view` | `{layouts: [{code, name, version, description, features, themes, settings, theme_codes}], themes, store_themes, fonts, tokens, social_networks, live: {version, layout_code, layout_name, theme, published_at}, draft: {revision, layout_code, theme, has_changes}}` |
| GET | `/design/draft` | `design.view` | `{revision, layout_code, layout_settings, theme: {source, ref, name, base, customised, exists}, tokens, contrast_warnings, modified, has_changes, problems}` (revision 0 = not saved yet) |
| PUT | `/design/draft` | `design.manage` | `{revision, layout_code?, layout_settings?, theme?: {source: platform\|store, ref}, tokens?}` → draft · 422 (keys `layout_code`, `theme`, `tokens.<t>`, `layout_settings.<group>.<field>`, `revision`) · 409 `CONFLICT` stale revision |
| DELETE | `/design/draft` | `design.manage` | reset to the live design → draft |
| POST | `/design/publish` | `design.publish` | `{revision, note?}` → 201 publication · 409 stale · 422 (draft problems) |
| GET | `/design/history?page=&per_page=` | `design.view` | publications newest first (`version, layout_code, layout_name, layout_available, theme, tokens, source, rolled_back_from, note, published_by, published_by_name, published_at, live`), `meta.pagination` |
| POST | `/design/history/{version}/rollback` | `design.publish` | `{note?}` → 201 new publication · 404 · 422 (layout no longer installed) |
| GET / POST | `/design/themes` | view / manage | list · `{name, base_theme, tokens?}` → 201 `{source: "store", ref, uuid, name, base_theme, tokens, contrast_warnings}` |
| PATCH / DELETE | `/design/themes/{uuid}` | `design.manage` | `{name?, tokens?}` (the draft follows if it uses the theme) · DELETE 409 while the draft uses it |
| GET / POST | `/design/assets` | view / manage | list `{id, kind, url, content_type, bytes, width, height, original_name, in_use}` · multipart `kind` + `file` → 201 · 422 · 503 no bucket |
| DELETE | `/design/assets/{id}` | `design.manage` | 409 while used by the draft or a publication |

Store host HTML (not JSON): `/` (storefront), `/__design/preview` (staff-only try-on preview): [STOREFRONT.md](STOREFRONT.md).

### Addendum A (Phase 05)
- `PUT /integrations/storage` takes `settings: {bucket, region, folder, cdn_url, max_upload_mb, allowed_types, delivery}` and `secrets: {access_key_id, secret_access_key}` (write-only). `read_only` is now empty for every integration.
- `POST /design/assets` answers **409 `MEDIA_STORAGE_NOT_CONFIGURED`** (`details.setup` = `/settings/integrations/storage`) until media storage is enabled and complete. `GET /design/assets` returns `meta.storage_ready`.
- Storefront HTML: `GET /stores` ("Our stores").

## 13. Endpoints (Phase 06): CMS, menus, media, forms

Design: [CMS.md](CMS.md). Store host, `/api/v1/admin`, staff session + CSRF, `_permission` on every route.

| Method | Path | `_permission` | Request → response |
|---|---|---|---|
| GET | `/pages?state=&search=&page=&per_page=` | `pages.view` | summaries `{uuid, is_home, title, slug, status, state, archive_action, archive_redirect, url, live, scheduled, has_changes, modified}` (home first), `meta.pagination` |
| POST | `/pages` | `pages.manage` | `{title, slug?, template?}` → 201 page (slug suggested from the title when empty; 422 when taken) |
| GET | `/pages/home` | `pages.view` | the home page; created and seeded on first use when the admin has `pages.manage`, else 404 until it exists |
| GET | `/pages/{uuid}` | `pages.view` | summary + `draft: {revision, title, slug, template, seo_title, seo_description, noindex, featured_media_id, content, modified, updated_by_name}` |
| PUT | `/pages/{uuid}` | `pages.manage` | `{revision, title?, slug?, template?, seo_title?, seo_description?, noindex?, featured_media_id?, content?}` → page · 422 (keys like `content.sections.0.columns.1.widgets.2.settings.url`) · 409 `CONFLICT` (`details.reason = stale_revision`; also when archived) |
| DELETE | `/pages/{uuid}/draft` | `pages.manage` | discard changes (draft = live version) |
| POST | `/pages/{uuid}/duplicate` | `pages.manage` | 201 copy ("Copy of …", free slug, new ids) |
| POST | `/pages/{uuid}/publish` | `pages.publish` | `{revision, go_live_at?, note?}` → 201 page; `go_live_at` ISO 8601 (or `YYYY-MM-DDTHH:MM` in the store time zone), future, ≤ 1 year · 422 · 409 |
| POST | `/pages/{uuid}/unpublish` | `pages.publish` | page no longer served (home → the layout's home page) |
| POST | `/pages/{uuid}/archive` | `pages.manage` | `{action: gone \| redirect, to?}` · 422 for the home page |
| POST | `/pages/{uuid}/restore` | `pages.manage` | back as an unpublished draft |
| GET | `/pages/{uuid}/versions` | `pages.view` | `{version, state: live \| scheduled \| old \| cancelled, source, title, slug, note, rolled_back_from, go_live_at, published_at, published_by_name}` newest first |
| POST | `/pages/{uuid}/versions/{n}/load` | `pages.manage` | copy into the draft |
| POST | `/pages/{uuid}/versions/{n}/rollback` | `pages.publish` | `{note?}` → 201 (new version, live now) |
| POST | `/pages/{uuid}/versions/{n}/cancel` | `pages.publish` | cancel a scheduled version · 409 when it went live or was cancelled |
| GET | `/widgets` | `pages.view` | `{widgets: [{type, name, category, icon, description, requires, available, fields}], categories, section_fields, templates, colors, pages, product_sources, limits}` |
| GET | `/menus` | `pages.view` | `{menus: {header, footer: {location, name, max_depth, saved, modified, items}}, sources, pages, has_locations}` |
| PUT | `/menus/{header\|footer}` | `pages.manage` | `{items: [{label, link: {kind: page\|home\|stores\|url\|source, page?, url?, source?}, new_tab, children}]}` → menu · 422 (keys like `items.0.children.1.link`) |
| DELETE | `/menus/{header\|footer}` | `pages.manage` | back to the automatic navigation |
| GET / POST | `/redirects` | view / manage | list (`search`) · `{from_path, to_path, status_code: 301\|302}` → 201 · 422 (loops, chains, reserved paths) |
| PATCH / DELETE | `/redirects/{id}` | `pages.manage` | |
| GET | `/media?search=&kind=&page=&per_page=` | `media.view` | `{id, kind, url, content_type, bytes, width, height, original_name, alt_text, title, in_use, used_in, created}`, `meta.storage_ready` |
| POST | `/media` | `media.manage` | multipart `file` (+ `alt_text`) → 201 · 422 · 409 `MEDIA_STORAGE_NOT_CONFIGURED` |
| GET / PATCH | `/media/{id}` | view / manage | `{alt_text?, title?}` |
| DELETE | `/media/{id}[?confirm=old_versions]` | `media.manage` | 409 `details.reason = in_use` (draft / live / scheduled / design) or `old_versions` (confirm to delete) with `details.used_in` |
| GET | `/forms/messages?status=&search=` | `forms.view` | messages (excerpt), `meta.unread` |
| GET / PATCH / DELETE | `/forms/messages/{uuid}` | view / manage / manage | PATCH `{status: new\|read\|archived}` |
| GET | `/forms/subscribers?status=&search=` | `forms.view` | `{uuid, email, name, status, consent_text, consented_at, unsubscribed_at, source_page_title, created}` |
| PATCH / DELETE | `/forms/subscribers/{uuid}` | `forms.manage` | PATCH `{status: unsubscribed}` only |
| GET | `/forms/subscribers/export?status=` | `forms.manage` | `text/csv` (UTF-8 with BOM), audited |

Paged responses may carry extra `meta` keys next to `pagination` (`storage_ready`, `unread`).

Store host HTML (not JSON): `/pages/{slug}`, `/__pages/preview/{uuid}[?version=n]` (staff, `pages.view`), `POST /forms/contact`, `POST /forms/newsletter`: [STOREFRONT.md](STOREFRONT.md).
