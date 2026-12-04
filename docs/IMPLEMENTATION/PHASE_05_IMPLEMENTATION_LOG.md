# Phase 05 — Implementation Log

Running record of Phase 05 implementation, written as the work happened.
- Plan: [PHASE_05_PLAN.md](PHASE_05_PLAN.md)
- Decisions: [PHASE_05_PLANNING_LOG.md](PHASE_05_PLANNING_LOG.md)

## Dependencies added

None. Phase 05 uses packages and extensions already installed:
- Bootstrap SCSS and JS, Vite
- PHP fileinfo and GD
- the AWS SDK `MockHandler` and laminas-diactoros in tests

## Deviations from the plan

| # | Plan said | Done instead | Why |
|---|---|---|---|
| D1 | Token contract in `storefront/theme-schema.json` | In code: `App\Storefront\Design\ThemeTokens` (definitions, fallbacks, validation, CSS output, contrast) | One source of truth used by validation, CSS output and contrast checks; the content is the same |
| D2 | Registries "cache their result" | Files are read once per request (shared container instance) | A handful of small JSON files; no cache to invalidate when a layout or theme is deployed |
| D3 | Theme editor preview "updates as colors change" | The try-on route accepts `&tokens=<json>` (unsaved colors, validated like a save) and the editor reloads the preview 0.5 s after the last change. The theme cards also draw a mock-up in the browser. | Shows exactly what the server renders, without saving |
| D4 | Manual check at phone width 390 px | Phone screenshots at **500 px** | Headless Chrome's smallest window is 500 px (measured: `innerWidth` = 500 at `--window-size=390`). 500 px is still below Bootstrap's 576 px breakpoint, so the phone layout is what's shown. |
| D5 | Manual check "in a browser" | Public storefront: screenshots in headless Chrome. Admin screens: covered by frontend tests, not screenshotted. | Headless Chrome can't carry the staff session for the admin. Please look at Online store → Design yourself. |
| D6 | — | The platform host's `/` now shows the "no store at this address" page | The CakePHP welcome page was removed (plan §1). The platform host never had a storefront. |
| D7 | — | Rollback doesn't change the draft | Unpublished work isn't thrown away by a rollback (documented in STOREFRONT_DESIGN.md §5) |

## Steps

### Step 0 — Approval (2026-12-04)
User: "approved". This covers the second version of the plan, the §1a previews and the §11 defaults.

### Step 1 — Permissions and schema
- `Permission`: `design.view`, `design.manage`, `design.publish`, with labels and the group "Store design". Not reserved (grantable); Super Admin gets them through `RoleCatalog::sync()` on migrate.
- Four tenant migrations, with table classes:
  - `20261204100000_CreateStoreThemes`
  - `…100100_CreateDesignDrafts`
  - `…100200_CreateDesignPublications`
  - `…100300_CreateStorefrontAssets`
- `bin/cake tenant migrate --all` applied them to alpha, beta, gamma and delta.

### Step 2 — Catalog: shared color contract, layouts, themes
- `ThemeTokens`:
  - 19 colors and 4 font tokens, with fallbacks
  - curated system font stacks (modernfontstacks.com, CC0)
  - validation, CSS output (including `-rgb` variants for Bootstrap) and a WCAG contrast check
- `LayoutDefinition`, `ThemeDefinition`, the `DesignCatalog` interface, and `FileDesignCatalog`:
  - reads `storefront/layouts/*/layout.json`, `storefront/themes/*.json` and layout-bundled `themes/`
  - extra roots via `Storefront.designPaths`, for tests
  - skips and reports invalid files
- `LayoutSettingsValidator`: the 7 field types, schema checks, partial validation, and re-validation (`resolve`) when a manifest changes.
- **Themes**: Daylight, Midnight, Terracotta and Meadow. All pass WCAG AA on all 9 pairs (checked before writing the tests).
- **Layouts**: Classic and Minimal, each with 7 settings groups and 4 required templates.
- **Bug caught by PHPStan**: the site-relative URL regex used `~` as its delimiter while `~` was also in the character class. Switched to `@`.

### Step 3 — Services and APIs
- `DesignService`:
  - draft (virtual until the first save)
  - `saveDraft` with optimistic revision (`SELECT … FOR UPDATE`)
  - discard, publish (transaction, next `version_no`), rollback, history, `live()` (falls back to the defaults if a layout disappears), `version()` and `combination()` (try-on, read-only)
- `StoreThemeService`: create from a platform theme, edit (the draft follows when it uses the theme), delete (409 while the draft uses it), at most 50 per store.
- `StorefrontAssetService`:
  - uploads checked from the file content; limits from the storage integration
  - `TenantStorage` with random names; delete blocked while in use; URLs for rendering
- `TenantStorageFactory`: a new injectable class, so tests can swap in a mocked S3.
- Controllers `DesignController`, `StoreThemesController` and `StorefrontAssetsController`, with 14 routes under `/api/v1/admin/design`, each carrying `_permission`.
- Settings → History now also lists `design.*` events. The dashboard checklist gains "Publish your store design".
- **Fixed during tests**:
  - `Entity::set(array)` is deprecated in Cake 5.2, so `patch()` is used.
  - The publish audit read a non-existent `theme_name` key.

### Step 4 — Storefront
- **View**: `StorefrontView` takes its templates only from the layout folder, then the shared folder.
- **Rendering**: `StorefrontRenderer` builds the view variables; `StaffViewer` recognises a staff session read-only; `StorefrontPage` bundles the services for injection.
- **Controllers**:
  - `Storefront\StorefrontController` (base): renders the page and sets CSP with a nonce, frame, noindex and cache headers, and handles maintenance
  - `HomeController`: `/`, previews of the draft and of versions, and 404 for every other path (a JSON 404 for `/api/...`)
  - `DesignPreviewController`: `/__design/preview`
- **Routes**: `/`, `/__design/preview`, and a final `/*` that renders the 404 page.
- **Removed**: the CakePHP `PagesController`, `templates/Pages/home.php` and `PagesControllerTest`.
- **Templates**:
  - shared elements: head, admin bar, announcement, brand, navigation, mobile menu (drawer or drop-down), sample products (previews only), social, address, scripts
  - Classic and Minimal: layout, header, footer, home, not found, maintenance
- **Build**:
  - `frontend/vite.config.ts` adds every `storefront/layouts/*/styles/layout.scss` and `src/storefront/main.ts` (Bootstrap collapse and offcanvas) automatically.
  - `ViteHelper::styles()` handles CSS-only entries.
- **Shell slip, fixed**: an inline heredoc turned `"\n"` in `ViteHelper` into a literal line break. Rewritten with the Edit tool (known pitfall, see the memory note).

### Step 5 — Admin SPA (`frontend/src/modules/design`)
- **Online store → Design**: live and draft summary cards, Preview draft, Discard, Publish (a confirmation that names the layout and theme, with an optional note), and a 409 message.
- **Tabs**:
  - **Layout**: live thumbnails, features, Use this layout
  - **Theme (colors)**: mock-up cards, readability badge, My themes, Rename, Delete
  - **Layout settings**: generated from the manifest, with logo and favicon upload
  - **History**: Preview and Roll back
- **Try-on dialog**: Phone / Tablet / Desktop, Compare with live, Use this / Close. Escape closes it; focus starts on Close.
- **Preview frames**: `PreviewFrame` renders at the real device width and scales down. Sandboxed without scripts.
- **Client changes**: `apiRequest` lets `FormData` set its own content type (uploads). New `PERMISSIONS.DESIGN_*` and a navigation entry.

### Tests
**Backend**:

| Test | Count |
|---|---|
| `DesignCatalogTest` (unit) | 9 |
| `DesignApiTest` | 11 |
| `StorefrontTest` | 10 |
| `StorefrontAssetsApiTest` | 7 |

- **Updated**:
  - `SettingsApiTest`: the dashboard checklist now has a design item.
  - `TenantAuthSchemaTest`: the 4 new tables are rolled back and re-created.
  - `TestTenants`: the new tables are emptied between tests.
- **Frontend**: `DesignScreens.test.tsx` (8 tests).
- **Pitfall**: on Windows, `exec('cp -r …')` from PHP runs under cmd, so the test copies fixture folders with PHP instead.

### Manual check through Apache on gamma (2026-12-04)
Signed in as `owner@gamma.test` (the password is in no file). The Super Admin had all three design permissions after the migration.

- **Library**: 2 layouts, 4 themes; no live version (default Classic + Daylight).
- **Draft**: saving Minimal + Terracotta with a hero heading and an announcement left the public `/` unchanged. `/?preview=draft` showed the draft with the session and the live store without it.
- **Try-on**: `/__design/preview` returned 200 with the session and 401 without.
- **Publishing**:
  - v1: Minimal + Terracotta; the public page switched to Minimal.
  - v2: Classic + Midnight, announcement on, underlined navigation.
  - Rollback to v1 created v3 (Minimal + Terracotta). History shows v3 (rollback, live), v2 and v1.
- **Screenshots** of the public storefront at 500, 820 and 1280 px, for Classic + Daylight, Minimal + Terracotta and Classic + Midnight:
  - the phone and tablet header shows the menu button; the desktop navigation is hidden on small screens
  - the Minimal split hero stacks on phones
  - text wraps without overflow
- **Fix from the screenshots**: the footer stopped mid-window on short pages. The body is now a flex column, so the footer stays at the bottom.
- **Afterwards**: signed out and deleted the cookie file. Gamma keeps its 3 design versions as test data; the live design is v3.

### Docs
- New: `docs/STOREFRONT_DESIGN.md`, `docs/STOREFRONT.md`.
- Updated:

| Doc | Change |
|---|---|
| API_STANDARDS | §12 |
| SECURITY | §12 |
| DATABASE_DESIGN | §8 |
| ARCHITECTURE | §6: rendering decided |
| TESTING_STRATEGY | §7 |
| DATABASE_RELATIONSHIPS, AUTH_ARCHITECTURE, DEPLOYMENT, DEPENDENCIES, README | Phase 05 additions |

### Final checks (2026-12-04)
- **Backend**: PHPUnit **316 tests / 2084 assertions OK** (`REQUIRE_TENANT_DB_TESTS=1`); PHPStan L8 no errors; PHPCS clean.
- **Frontend**: vitest **44 passed** (run from PowerShell); `tsc` and oxlint clean; build OK.
- **Secrets check**: clean on all 111 staged files.
- **Record**: [PHASE_05_RECORD.md](PHASE_05_RECORD.md). Tracker set to **Awaiting review**.

## Addendum A: store-owned S3 and store locations (2026-12-04)

Plan: [PHASE_05_ADDENDUM_A_PLAN.md](PHASE_05_ADDENDUM_A_PLAN.md). Decisions P5-D8 … P5-D10. User: "approved".

### A1: Each store's own S3 (P5-D8, P5-D9)
- **`IntegrationCatalog` `storage`**:
  - new fields: `bucket` and `region` (required, format-checked), `folder` (new `folder` type; default null, shown and saved as the store uuid via `storeDefaults()`), `cdn_url` (https)
  - secrets `access_key_id` and `secret_access_key` (required)
  - `readOnly()` now returns nothing for every integration
- **`IntegrationService`**: applies `storeDefaults()` in get / save / test. New `mediaStorage()` (settings + decrypted keys when enabled and complete) and `mediaSettings()` (no keys; used for the CSP).
- **`TenantStorage`**: built from settings (`fromSettings()`), with folder validation (`validFolder()`). `platformConfig()` / `forTenant()` removed.
- **`TenantStorageFactory`**: depends on `IntegrationService`; adds `imageOrigins()` for the CSP.
- **`StorageTester`**: tests with the store's keys; `describe()` maps AWS error codes to safe messages.
- **Uploads**: `StorefrontAssetService` answers 409 `MEDIA_STORAGE_NOT_CONFIGURED` (new `ErrorCode`); `GET /design/assets` returns `meta.storage_ready`.
- **Storefront CSP**: `img-src` uses the store's own CDN or bucket hosts; new `frame-src` (`'none'`, or Google on `/stores`).
- **Config**: the `Storage.s3` block removed from `config/app.php`, `.env.example` and `tests/bootstrap.php`.
- **Bug caught by a test**: the CDN pattern used `~` both as its delimiter and inside the pattern (a repeat of the Phase 05 slip). `CatalogsTest::testEveryIntegrationPatternIsAValidRegex` now guards every pattern.

### A2: Locations (P5-D10)
- **Migration** `20261204110000_AddLocationFieldsToBusinessAddresses`: email, latitude/longitude, opening_hours JSON, show_in_footer / show_in_locator / pickup_available / is_active. Existing rows: footer = primary.
  - **Bug caught by the rollback test**: a `changeColumn` (comment only) was irreversible, so it was removed. The type list is enforced in code.
- **`AddressService`**:
  - types now include `store`; validation for email, coordinates (both or neither) and opening hours (`HH:MM`, open before close, 7 days, note)
  - the primary location must stay active
  - `storefront()` returns the footer and locator lists
  - fixed the Phase 04 deprecated `Entity::set(array)` → `patch()`
- **Storefront**:
  - `StorefrontRenderer` passes `footerLocations`, `locatorLocations`, `timezone` and an automatic "Our stores" navigation link
  - `OpeningHours::status()` gives "Open now" in the store time zone
  - `LocationsController` serves `/stores`, with a shared template `storefront/shared/templates/Storefront/stores.php`
  - the `sf_address` element shows the footer locations
  - the layout footer setting is now labelled "Show your footer locations"
- **Dashboard checklist**: "Add your store locations" → `/settings/locations`.

### A3: Admin SPA
- **Settings → Locations** (`LocationsPage`, replaces `AddressesPage`; `/settings/addresses` redirects):
  - type, email, map pin with a "Check the pin in Google Maps" link
  - weekly hours editor (Closed / open–close, note)
  - footer, Our stores, pick-up, active and primary switches; badges in the list
- **Media storage screen**:
  - editable bucket, region, folder and CDN
  - write-only key fields (generic secret rendering)
  - "Recommended AWS permissions" with an IAM policy for the entered bucket and folder
  - a warning when the bucket or folder is changed
- **Design → Layout settings**: logo and favicon fields show "Set up media storage first" with a link while storage isn't ready.

### A4: Docs and briefs
- **CHANGE_REQUESTS**: CR-02.
- **Briefs**: Phase 07 (images use the store's S3), 13 (collect in store), 16 (stock per location), 18 (pick-up / ship-from).
- **Updated**: STORE_SETTINGS §5 (P4-D2/D3 superseded), STOREFRONT, STOREFRONT_DESIGN §8, DEPLOYMENT (server S3 settings removed), SECURITY §12.1, API_STANDARDS, DATABASE_DESIGN, TESTING_STRATEGY.

### A5: Tests
- **Rewritten** (Phase 04 storage tests): `IntegrationsApiTest::testStoreConfiguresItsOwnS3WithWriteOnlyKeys` and `testStorageTestUsesTheStoresOwnKeys`.
- **New**:
  - `CatalogsTest`: 2 tests
  - `TenantStorageTest::testBuiltFromTheStoresOwnSettings`
  - `LocationsTest` (4)
  - frontend: media storage screen, Locations screen, "set up media storage first"
- **Updated**: `StorefrontAssetsApiTest` (409 code, CSP origins).

### Manual check through Apache on gamma
Signed in as `owner@gamma.test`; the password is in no file.
- Media storage: folder defaults to the gamma uuid; bucket, region and keys are missing; `storage_ready` false. A logo upload answered `MEDIA_STORAGE_NOT_CONFIGURED`, "Set up media storage first…".
- Added two locations: "Gamma FC Road shop" (shop, pin, weekly hours, locator, footer, pick-up) and "Gamma Baner pick-up" (pick-up point, locator).
- The home page shows the "Our stores" link in the desktop and mobile menus. `/stores` returned 200.
- Screenshots at 500 and 1280 px:
  - cards with type badge, "Open now", address, contacts, pick-up note, weekly hours with today in bold, holiday note, Get directions
  - the phone layout stacks
  - no map, because gamma has no Google Maps key
- The footer of the live Minimal layout doesn't show locations: its "Show your footer locations" setting is off by default. This is a layout setting, by design.
- Signed out and deleted the cookie file. **Gamma keeps the two test locations.**
- **Not tested against real AWS**: there are no store S3 credentials locally. The connection test and uploads are covered by mocks; please enter a real bucket and keys in gamma's Media storage to try them.

### Final checks
- **Backend**: PHPUnit **322 tests / 2201 assertions OK**; PHPStan L8 no errors; PHPCS clean.
- **Frontend**: vitest **45 passed**; `tsc` and oxlint clean; build OK.
- **Secrets check**: clean on all 141 staged files. It first flagged a fake AWS-style key ID in a test, which was replaced with an obviously fake value.

### Commit and approval (2026-12-04)
- User: "commit" → `dd24ace` (141 files; secrets check clean). Before committing, a stale `STORAGE_CDN_URL` mention in STOREFRONT.md §6 was corrected to the store's Media storage CDN setting.
- User: "push" → `origin/main` at `dd24ace`.
- User: "approved" → Phase 05 marked **Complete**.
- Unrelated to Phase 05, the same day: Onboarding admin CSS (spacing utilities `mb-1..3` / `mt-1..3` and a soft `.card-header` background) committed in onboardai-cake `69169f4`; that repo has no remote, so it is not pushed.
