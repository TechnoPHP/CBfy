# Testing Strategy

## 1. Commands

| What | Command | Where |
|---|---|---|
| PHP unit + integration + API | `vendor/bin/phpunit` (or `composer test`) | repo root |
| Coding standard | `composer cs-check` (`cs-fix` to auto-fix) | repo root |
| Static analysis (level 8) | `composer stan` | repo root |
| All PHP checks | `composer check` | repo root |
| Frontend lint / types / tests / build | `npm run lint`, `npm run typecheck`, `npm test`, `npm run build` | `frontend/` |
| Secrets check | `bash scripts/ci/check-no-secrets.sh` | repo root |
| Migrations | `composer migrate`, `composer migrate:rollback`, `composer migrate:status` | repo root |

CI (`.github/workflows/ci.yml`) runs all of the above on every push/PR, with MySQL 8.4 and the same least-privilege user script as local dev.

## 2. Test database

- `test` connection → `ecommerce_core_test` (migrator account, because fixtures need DDL).
- `tests/bootstrap.php` builds the schema from `config/Migrations` via `Migrator`, rebuilding when migrations change.
- Never point tests at a development or production database.
- **Tenant test databases (Phase 02):** `tnt_testalpha` and `tnt_testbeta`, each with its own `_app`/`_mig` accounts, are (re)created by `tests/TestSuite/TestTenants.php` through the dev/test provisioner account at the start of a run (fresh passwords every run). Without `TENANT_PROVISIONER_*` these tests are **skipped** locally; CI sets `REQUIRE_TENANT_DB_TESTS=1`, so there they **fail** instead of skipping.
- Test hosts: platform `localhost`; stores `alpha.test.local`, `beta.test.local` (`tests/bootstrap.php` sets tenancy config and an in-memory registry cache).

## 3. Test layers

| Layer | Purpose | Phase 01 examples |
|---|---|---|
| Unit | Pure logic, no I/O | EnvironmentGuard, RequestIdMiddleware, ApiErrorMapper, RedactingJsonFormatter, HealthCheckService, ViteHelper |
| Integration | Real DB / framework wiring | DatabaseHealthCheck (good and bad credentials), IdempotencyKeysSchema (columns, indexes, unique constraint) |
| API | Full HTTP stack via `IntegrationTestTrait` | HealthController (envelope, 200/503/404/405, request id, CSRF exemption, debug on/off, no leakage), SpaController |
| Frontend unit/component | Vitest + Testing Library | API client (envelope, errors, network, invalid JSON), SystemStatusPage (loading, ready, degraded, error + retry, empty) |
| Migration | migrate → rollback → migrate | CI step on core DB; manual record in the phase log |
| Authorization | Every protected endpoint: allowed + denied roles | **Implemented (Phase 03):** `AuthRoutesTest` (every admin/customer route declares `_permission`; reserved permissions on store-admin management), `StaffManagementApiTest` (store-created roles, even one with every non-reserved permission, get 403 on every staff/roles/audit endpoint; Super Admin rules), `RoleManagementApiTest` (only Super Admin built in; create / assign / rename / delete; reserved refused), `RoleCatalogTest`, platform API tests. Tests create the roles they need with `AuthTestCase::ensureRole()`. Every later phase adds allowed + denied tests for its own permissions. |
| Authentication | Sessions, CSRF, lockout, rate limits, tokens, admin/customer separation | **Implemented (Phase 03):** `StaffAuthApiTest`, `CustomerAuthApiTest`, `AuthSeparationAndIsolationTest` (real tenant DBs; frozen clock moved with `AuthTestCase::travel()` for timeouts and token expiry) |
| **Tenant isolation** | Two tenants minimum: no cross-tenant reads/writes via API, cache, files, jobs, logs | **Implemented (Phase 02; auth in Phase 03):** `TenantIsolationTest` (real DBs: alpha/beta → different DBs and accounts, alpha→beta→alpha without leakage, exception mid-request, spoofed headers, grant isolation, worker scope, no secrets in logs), `TenantHttpTest` (status policy, pages, readiness), push API tests. Mandatory for every later phase touching tenant data. |

## 4. Rules

- Each phase adds tests for its own acceptance criteria; existing tests must keep passing.
- Bugs get a failing test first.
- Mock external services at the adapter boundary only; never call real payment/tax/shipping APIs in CI.
- Use the DI container's `mockService()` for service fakes in API tests.
- No coverage driver is installed locally (no xdebug/pcov). Coverage reporting is optional and can be added in CI later.

## 5. Writing authentication / authorization tests (Phase 03)

- Extend `App\Test\TestSuite\AuthTestCase`: both test stores (`tnt_testalpha`, `tnt_testbeta`) are registered and migrated (with roles), auth tables are emptied before each test, mail is captured (`assertMailSentTo`, `lastMailedToken()`).
- Send requests with `$this->call($store, $method, $path, $body, $cookies)`: it targets the store host, adds a valid CSRF cookie + `X-CSRF-Token` header (pass `false` to test CSRF failures) and sends **only** the cookies you pass.
- Create accounts directly with `createStaff()` / `createCustomer()`; sign in with `loginStaff()` / `loginCustomer()` (returns the session cookie value).
- Move time with `travel($seconds)` (the clock is frozen per test run; it is reset in `tearDown`).
- Cake's `enableCsrfToken()` only adds the token to form data, not to a header: JSON API tests must use `call()`.
- For every new permission: one allowed-role test and one denied-role test, plus the route's `_permission` (checked by `AuthRoutesTest`).

## 6. Settings & integrations tests (Phase 04)

- `SettingsApiTest` / `IntegrationsApiTest` extend `AuthTestCase` (real test stores; the new tables are emptied per test).
- Replace connection testers with fakes through the container: `$this->mockService(SmtpTester::class, fn() => new class (...) extends SmtpTester { ... })` — no real SMTP/AWS in tests. `TenantStorage` is unit-tested with the AWS SDK `MockHandler`.
- Every secret-handling test asserts the plain value **and** the ciphertext are absent from the response, the audit rows and the captured logs.
- MySQL JSON columns may re-order keys: compare decoded JSON with `assertEquals`.

## 7. Storefront and design tests (Phase 05)

| Test | Covers |
|---|---|
| `tests/TestCase/Storefront/DesignCatalogTest.php` (unit) | Every shipped layout and theme is valid; platform themes pass WCAG AA; token and layout-setting validation (CSS injection, `javascript:` / `//` URLs, unknown fields); re-validation when a manifest changes; new layouts and themes are picked up from files alone; broken manifests are skipped and reported. Fixture layouts are written to `TMP` and removed. |
| `DesignApiTest` | Draft → publish → history → rollback, per-layout settings, stale revisions (409), custom themes (the draft follows, published snapshots don't), layout theme limits (a test layout via `Configure::write('Storefront.designPaths', [...])`), permissions, isolation, dashboard and history |
| `StorefrontTest` | Default design; drafts invisible until published; preview only with `design.view`; try-on preview (401/403/404, unsaved colors validated, never writes); every layout × theme renders responsive markup; escaping; CSP / frame / noindex headers; maintenance (503 for visitors, bar for admins, a customer session doesn't count); 404; the platform host has no storefront |
| `StorefrontAssetsApiTest` | Mocks `TenantStorageFactory` (AWS `MockHandler`) and uploads real PNGs made with GD. Covers disguised files and SVG refused, favicon rules, store media limits, no bucket (503), in-use delete (409), isolation. |
| `frontend/src/modules/design/DesignScreens.test.tsx` | Layout thumbnails and "Use this layout"; try-on devices and compare; theme mock-ups; customise colors (readability warning, save as my theme); publish confirmation and stale-draft message; history rollback; layout settings errors; read-only mode |

Responsive check in a real browser: headless Chrome's smallest window is 500 px, so the "phone" screenshots are taken at 500 px (below Bootstrap's 576 px `sm` breakpoint), plus 820 and 1280.

### Addendum A tests
- `IntegrationsApiTest`:
  - store-configured S3: validation and write-only keys, with no key in any response, audit row, log or plain database column
  - `storage_ready` follows enabled/disabled
  - the storage test receives the store's decrypted keys
  - readable AWS messages
- `CatalogsTest`: every integration field pattern is a valid regex (two delimiter bugs were caught this way); media storage values validated.
- `TenantStorageTest`: built from store settings; folder rules.
- `StorefrontAssetsApiTest`: 409 `MEDIA_STORAGE_NOT_CONFIGURED`; CSP `img-src` uses the store's CDN.
- `tests/TestCase/Controller/Storefront/LocationsTest.php`:
  - location fields and validation
  - footer selection and inactive locations
  - "Our stores" page (404 when empty, the menu link, hours, pick-up note, directions, the map and `frame-src` only with Google Maps enabled, isolation)
  - "Open now" in the store time zone
- Frontend `SettingsScreens.test.tsx`: the media storage screen (write-only keys, bucket-change warning) and the Locations screen (pin link, hours, flags). `DesignScreens.test.tsx`: "Set up media storage first" link.

## 8. CMS tests (Phase 06)

- **Unit** (`tests/TestCase/Cms/`): `FieldValidatorTest` (every field type; HTMLPurifier cleaning; links, colors, videos), `WidgetRegistryTest` (every shipped widget valid, defaults pass, adding a folder adds a widget, broken ones skipped), `PageContentTest` (structure, limits, error paths, resolve, references).
- **HTTP** (real test tenants): `PagesApiTest` (create → preview → publish; drafts never public; versions, load, rollback; scheduling with the frozen clock; cancel; address change → 301; archive / restore / unpublish; duplicate; home page; permissions; isolation), `MenusApiTest` (six levels, mega menu and drill-down markup, hidden unpublished links, sample categories only in previews, footer depth, fallback, cache cleared on publish), `MediaApiTest` (upload to the mocked store S3, alt text, delete rules, rendering), `RedirectsApiTest`, storefront `CmsPagesTest` (every widget × every layout × every theme, public vs preview, templates, visibility, CSP for videos, maintenance), storefront `FormsTest` (contact saved and mailed, errors re-shown, CSRF / time / honeypot, rate limit, newsletter consent and uniqueness, inbox, CSV export, permissions).
- `CmsTestTrait` (tests/TestSuite): page helpers, HTML requests, media rows, S3 mock.
- **Frontend**: `modules/cms/builder.test.ts` (builder state, undo/redo, server error mapping, menu tree editing, countdown), `modules/cms/CmsScreens.test.tsx` (navigation, pages list, builder add / edit / autosave / errors / publish / read-only / conflict, menus, media, messages).
- **Do not run two PHPUnit processes at once**: they share the test tenant databases and truncate each other's tables.
