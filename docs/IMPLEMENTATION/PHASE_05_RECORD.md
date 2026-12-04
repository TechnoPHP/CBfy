# Phase 05 — Completion Record

**Phase:** Theme management (layouts and themes)
**Status:** Complete: implemented 2026-12-04, including **Addendum A** (store-owned S3, store locations); approved by the user 2026-12-04 ("approved"). Committed in `dd24ace` and pushed.

## 1. Summary

Stores now have a public **storefront** and an **Online store → Design** area in the admin.

**Layouts and themes**, as the user defined them:
- **Layouts** are page structures, as platform code: **Classic** and **Minimal**.
- **Themes** are color combinations with fonts: **Daylight**, **Midnight**, **Terracotta** and **Meadow**, plus each store's own custom themes.
- Any theme works with any layout through one shared list of named colors.
- More layouts and themes can be added as files, with no core changes.

**Choosing:**
- Layout cards show a **live thumbnail** of the real storefront.
- Theme cards show a **mini store mock-up** and a readability badge.
- A **try-on preview** shows any layout + theme at Phone / Tablet / Desktop, optionally next to the live design.
- The color editor previews unsaved colors as they change.

**Draft → publish → history:**
- Every change goes into a draft that customers never see.
- Admins can preview the draft on the real storefront.
- Publish creates a numbered version; Roll back publishes a copy of an old version.

**Also included:**
- Logo and favicon upload into the store's folder.
- The layout's own 404 and maintenance pages.
- Three new permissions that the Super Admin can grant.

### Addendum A (requested during review, approved 2026-12-04)
- **The store's own S3 for all images** (P5-D8). Settings → Integrations → Media storage now takes:
  - bucket, region, folder (default: the store uuid), optional CDN
  - the AWS access key ID and secret access key, encrypted and write-only

  "Test connection" uses the store's keys and gives readable AWS messages. The server `.env` bucket is gone (Phase 04 P4-D2 superseded).
- **Uploads wait for it** (P5-D9): "Set up media storage first" with a link. The storefront shows the store name until a logo exists.
- **Locations** (P5-D10). Settings → Addresses became Settings → Locations:
  - types: office, shop/branch, warehouse, pick-up point, other
  - email, map pin, weekly opening hours
  - show in footer / on "Our stores", pick-up available, active
- **"Our stores" page** (`/stores`): opening hours with "Open now", directions, a Google map when Maps is enabled, and an automatic menu link.
- **Recorded as CR-02** for later phases: stock per location (16), collect in store (13), pick-up and ship-from (18).

## 2. Files

### New

**Platform layouts and themes** (`storefront/`)
- `themes/{daylight, midnight, terracotta, meadow}.json`
- `layouts/{classic, minimal}/`:
  - `layout.json`
  - `styles/layout.scss`
  - `templates/layout/default.php`
  - `templates/element/{header, footer}.php`
  - `templates/Storefront/{home, not_found, maintenance}.php`
- `shared/styles/_base.scss`
- `shared/templates/element/`: `sf_head`, `sf_admin_bar`, `sf_announcement`, `sf_brand`, `sf_nav_links`, `sf_menu_toggle`, `sf_mobile_menu`, `sf_products`, `sf_social`, `sf_address`, `sf_scripts`

**Tenant migrations** (`config/Migrations/Tenant/`)
- `20261204100000_CreateStoreThemes`
- `20261204100100_CreateDesignDrafts`
- `20261204100200_CreateDesignPublications`
- `20261204100300_CreateStorefrontAssets`

**Backend**
- `src/Model/Table/{StoreThemes, DesignDrafts, DesignPublications, StorefrontAssets}Table.php`
- `src/Storefront/Design/`:
  - `ThemeTokens`, `LayoutDefinition`, `ThemeDefinition`
  - `DesignCatalog`, `FileDesignCatalog`, `LayoutSettingsValidator`
  - `DesignService`, `StoreThemeService`, `StorefrontAssetService`
- `src/Storefront/{StaffViewer, StorefrontRenderer, StorefrontPage}.php`
- `src/Storage/TenantStorageFactory.php`
- `src/View/StorefrontView.php`
- `src/Controller/Storefront/{StorefrontController, HomeController, DesignPreviewController}.php`
- `src/Controller/Api/V1/Admin/{Design, StoreThemes, StorefrontAssets}Controller.php`

**Frontend**
- `frontend/src/storefront/main.ts`
- `frontend/src/modules/design/`:
  - `api.ts`, `devices.ts`
  - `DesignPage.tsx`, `LayoutsTab.tsx`, `ThemesTab.tsx`, `ThemeEditor.tsx`, `LayoutSettingsTab.tsx`, `HistoryTab.tsx`
  - `TryOnDialog.tsx`, `PreviewFrame.tsx`, `ThemeMockup.tsx`
  - `DesignScreens.test.tsx`

**Tests**
- `tests/TestCase/Storefront/DesignCatalogTest.php`
- `tests/TestCase/Controller/Storefront/StorefrontTest.php`
- `tests/TestCase/Controller/Api/V1/Admin/{DesignApiTest, StorefrontAssetsApiTest}.php`

**Docs**
- `docs/STOREFRONT_DESIGN.md`, `docs/STOREFRONT.md`
- `docs/IMPLEMENTATION/PHASE_05_{PLAN, PLANNING_LOG, IMPLEMENTATION_LOG, RECORD}.md`

### Changed

| Area | Files and change |
|---|---|
| Backend | `src/Auth/Permission.php`: 3 permissions |
| | `src/Application.php`: DI |
| | `src/Settings/DashboardService.php`: design checklist item |
| | `src/Controller/Api/V1/Admin/SettingsController.php`: history includes `design.*` |
| | `src/View/Helper/ViteHelper.php`: `styles()` for CSS entries |
| Config | `config/routes.php`: 14 admin API routes and 3 storefront routes |
| Frontend | `frontend/vite.config.ts`: layout CSS entries and the storefront script |
| | `frontend/src/shared/api/client.ts`: FormData uploads |
| | `frontend/src/modules/auth/api.ts`: permission names |
| | `frontend/src/app/{navigation.ts, routes.tsx}` |
| Tests | `tests/TestSuite/TestTenants.php`: new tables emptied |
| | `SettingsApiTest`: checklist |
| | `TenantAuthSchemaTest`: new tables |
| Docs | API_STANDARDS, SECURITY, DATABASE_DESIGN, DATABASE_RELATIONSHIPS, AUTH_ARCHITECTURE, ARCHITECTURE, DEPLOYMENT, DEPENDENCIES, TESTING_STRATEGY, README, PHASE_TRACKER |

### Addendum A files
- **New**:
  - `config/Migrations/Tenant/20261204110000_AddLocationFieldsToBusinessAddresses.php`
  - `src/Storefront/OpeningHours.php`
  - `src/Controller/Storefront/LocationsController.php`
  - `storefront/shared/templates/Storefront/stores.php`
  - `frontend/src/modules/settings/LocationsPage.tsx`
  - `tests/TestCase/Controller/Storefront/LocationsTest.php`
  - `docs/IMPLEMENTATION/PHASE_05_ADDENDUM_A_PLAN.md`
- **Changed**:
  - `IntegrationCatalog`, `IntegrationService`, `StorageTester`
  - `TenantStorage`, `TenantStorageFactory`
  - `StorefrontAssetService` + controller, `ErrorCode`
  - `AddressService`, `DashboardService`
  - `StorefrontRenderer`, `StorefrontPage`, `StorefrontController` (CSP)
  - `Application` (DI)
  - `config/app.php`, `config/.env.example`, `config/routes.php`
  - shared `sf_address` element and `_base.scss`; both `layout.json` and Classic `footer.php`
  - frontend: `IntegrationPage`, settings `api.ts`, `SettingsLayout`, routes, design `api.ts` and `LayoutSettingsTab`
  - tests: `IntegrationsApiTest`, `StorefrontAssetsApiTest`, `CatalogsTest`, `TenantStorageTest`, `tests/bootstrap.php`, `SettingsScreens.test.tsx`, `DesignScreens.test.tsx`
  - docs: CHANGE_REQUESTS (CR-02), briefs 07 / 13 / 16 / 18, STORE_SETTINGS, STOREFRONT, STOREFRONT_DESIGN, DEPLOYMENT, SECURITY, API_STANDARDS, DATABASE_DESIGN, TESTING_STRATEGY
- **Removed**: `frontend/src/modules/settings/AddressesPage.tsx`

### Removed
- `src/Controller/PagesController.php`
- `templates/Pages/home.php` (the CakePHP welcome page)
- `tests/TestCase/Controller/PagesControllerTest.php`

### Onboarding
No changes. Stores created from a template store inherit its design through the database and folder copy Onboarding already does.

### Local environment (not in git)
- Tenant migrations applied to alpha, beta, gamma and delta.
- `webroot/build` rebuilt.
- Gamma has 3 test design versions; v3 (Minimal + Terracotta) is live.

## 3. Migrations and schema

- Four tenant tables: `store_themes`, `design_drafts`, `design_publications`, `storefront_assets` ([DATABASE_DESIGN.md §8](../DATABASE_DESIGN.md)).
- Migrate → rollback → migrate is tested.
- No core-database changes.

## 4. APIs and permissions

**Admin API**, under `/api/v1/admin` ([API_STANDARDS.md §12](../API_STANDARDS.md)):
- `GET /design`
- `GET|PUT|DELETE /design/draft`
- `POST /design/publish`
- `GET /design/history`
- `POST /design/history/{v}/rollback`
- `GET|POST /design/themes`, `PATCH|DELETE /design/themes/{uuid}`
- `GET|POST /design/assets`, `DELETE /design/assets/{id}`

**Storefront HTML** ([STOREFRONT.md](../STOREFRONT.md)):
- `/`, with `?preview=draft` and `?preview_version=n` for admins
- `/__design/preview`: staff-only try-on
- a 404 page for every other path

**Permissions** (grantable; Super Admin always has them):

| Permission | Allows |
|---|---|
| `design.view` | see and preview |
| `design.manage` | edit the draft, custom themes and images |
| `design.publish` | publish and roll back |

## 5. Frontend

**Admin: Online store → Design**
- Live and draft summary: Preview draft, Discard, Publish (confirmation names the layout and theme; optional note).
- **Layout** tab: live thumbnails, features, Use this layout.
- **Theme (colors)** tab: mock-ups, readability badge, Customize, My themes.
- **Layout settings** tab: generated from the layout's definition, with logo and favicon upload.
- **History** tab: Preview and Roll back.
- **Try-on dialog**: Phone / Tablet / Desktop and Compare with live.
- Read-only without the manage permission; no Publish button without the publish permission.
- Accessible tabs, labelled fields, Escape closes the dialog.

**Storefront**
- Server-rendered Classic and Minimal layouts.
- Mobile menu: slide-in panel or drop-down.
- A product grid that follows the per-device settings. It shows sample products in previews only.
- Footer with the Phase 04 primary address and contacts.

## 6. Tests and exact results (2026-12-04, local)

**Backend**
- `REQUIRE_TENANT_DB_TESTS=1 vendor/bin/phpunit`: **OK (322 tests, 2201 assertions)**, Addendum A included. Before Addendum A: 316 / 2084.
  - 37 new tests: 9 unit, 28 HTTP.
  - 3 tests updated.
  - The 6 CakePHP `PagesControllerTest` tests were removed with the page.
- PHPStan level 8: **No errors**.
- PHPCS (`src tests config/Migrations`): **clean**.
- Secrets check on all 141 staged files (after Addendum A): **No secrets detected**.

**Frontend**
- vitest: **45 passed** (9 new across Phase 05; the Phase 04 storage screen test was replaced).
- `tsc -b`, oxlint: clean.
- Production build: OK. It builds the admin, the storefront script and each layout's CSS.

**Manual check through Apache on gamma** (details in the implementation log)
- Library, draft privacy, previews (200 with a session, 401 without), publish, live switch, rollback and history all work.
- Public storefront screenshots at 500, 820 and 1280 px for three layout + theme pairs.
- The footer position was fixed after the screenshots.

## 7. Acceptance criteria (phase brief §2)

| Criterion | Status | Evidence |
|---|---|---|
| Store A can't see or activate store B's theme configuration | Met | `DesignApiTest::testStoresDoNotSeeEachOthersDesign`: B sees no draft, themes or history of A; can't use or edit A's theme; A's session on B → 401. `StorefrontTest::testDraftsDoNotAffectTheStorefrontUntilPublished`: B's storefront is unchanged. `StorefrontAssetsApiTest::testPermissionsAndIsolation` |
| Drafts don't affect the public storefront until published | Met | `StorefrontTest::testDraftsDoNotAffectTheStorefrontUntilPublished`; custom-theme edits don't touch the live snapshot (`DesignApiTest::testStoreThemes`); checked on gamma |
| Published theme can be previewed and rolled back | Met | `StorefrontTest::testPreviewsOnlyForAdminsWhoMayViewTheDesign` (draft and `preview_version`, staff with `design.view` only); `DesignApiTest::testDraftPublishHistoryAndRollback`; rollback on gamma |
| Invalid settings are rejected safely | Met | `DesignCatalogTest` (tokens, layout fields, manifests); `DesignApiTest::testInvalidChangesAreRejected` (422, nothing saved); `StorefrontTest::testTextSettingsAreEscaped`; invalid preview colors → 404; disguised uploads refused |
| Responsive storefront rendering is verified | Met | `StorefrontTest::testEveryLayoutRendersResponsivelyWithEveryTheme` (2 layouts × 4 themes: viewport, mobile menu, responsive grid, layout CSS); screenshots at 500, 820 and 1280 px |
| Existing regression tests pass | Met | 316 / 316; vitest 44 / 44 |

## 8. Outstanding issues, limitations, deferred items

**Plan deviations D1–D7** are in the implementation log. The main ones:
- The phone check used 500 px, because headless Chrome can't go narrower.
- The admin screens were checked by tests, not screenshots. **Please look at Online store → Design in your browser.**
- The platform host's `/` now shows "no store at this address".
- A rollback leaves the draft unchanged.

**Things to know**
- **Addendum A, real AWS not tried**: there are no store S3 credentials locally, so the connection test and uploads are covered by mocks. Enter a real bucket and IAM keys in gamma's Media storage to try them.
- **Addendum A, Onboarding**: Onboarding's template-image copy goes into the platform bucket, which stores no longer use. Recorded as a follow-up (CR-02).
- **Addendum A, existing images**: changing the bucket or folder leaves existing images behind. The screen warns; images are not copied.
- **Admin access**: to see Online store → Design, sign in as a Super Admin. Other roles need `design.view` (and `manage` / `publish` to change things), which the Super Admin grants in Roles.
- **Logo upload** needs the S3 settings in `config/.env` (Phase 04 note). Without them the upload says "Media storage is not configured on the server". Tests use a mocked S3.
- **CSS size**: each layout's CSS includes all of Bootstrap (about 32 KB gzipped); it can be trimmed later.
- **Image URLs**: without a CDN they are signed for 15 minutes. That is fine for pages rendered per request; set `STORAGE_CDN_URL` before adding page caching.
- **Not done yet**:
  - Menus and CMS pages: Phase 06. The header shows Home only.
  - Products on the storefront: Phase 07. Sample products appear only in previews.
  - Customer sign-in pages on the storefront.
  - Full SEO: Phase 20.
  - Limiting layouts or themes by plan.
  - Themes managed by platform staff without a deployment. `DesignCatalog` is the place to add that.
- **Push needed**: CI hasn't run on Phase 05 yet.

## 9. What Phase 06 can rely on

- `StorefrontController::renderPage()` / `renderLive()`, `StorefrontRenderer` and `StorefrontView`: new storefront pages render in the live layout and theme, with the same headers and preview handling.
- The `navigation` view variable, which Phase 06 menus replace.
- Each layout's `templates/Storefront/*` and the shared elements. CMS widgets can use the `--sf-*` tokens and `.sf-*` classes.
- The draft → publish → history pattern (`DesignService`) as a model for page drafts and revisions.
- `TenantStorage` / `TenantStorageFactory` and the upload checks in `StorefrontAssetService`, for page media.

## 10. Confirmation

Phase 05 is implemented and the tests above pass. Phase 06 was not started.

Approved by the user on 2026-12-04. Committed in `dd24ace` and pushed to `origin/main`.
