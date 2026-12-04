# Phase 06 — Completion Record

**Phase:** CMS & visual page builder
**Status:** Complete: implemented 2026-12-04; approved by the user 2026-12-04 ("approve"). Committed in `e879a8c`; CI pending push.

## 1. Summary

Store admins can now build their storefront's pages themselves.

**Online store → Pages**
- Pages with a title, address (`/pages/<slug>`), template (standard, full width, landing), SEO title and description, "hide from search engines" and a sharing image.
- The **page builder**: widget library, the page as sections → columns → widgets, settings generated from each widget's schema, drag and drop (mouse, touch, keyboard) plus move buttons, duplicate, delete, show / hide per device, undo / redo, automatic draft saving, and a live preview at Phone / Tablet / Desktop.
- **Publish now or schedule** for later (no background job needed), **versions** with preview, "load into editor", roll back and cancel schedule, **discard changes**, **unpublish**, **archive** (410 or a redirect) and **restore**.
- The **home page** is a builder page too (P6-D1), seeded from the current layout's hero. `/` switches to it when it is published.
- **Redirects**: automatic when a published page's address changes; manual ones in Pages → Redirects.

**26 widgets** (the brief's list): heading, text, image, gallery, video, image with text, button, spacer, divider, hero / slider, promo banner, countdown, testimonials, logos, FAQ, call to action, social links, map, contact form, newsletter, product grid, featured / new / best-selling, product carousel, category grid, category carousel, product reviews. Product, category and review widgets can be placed now; they show labelled samples in previews and appear publicly once Phase 07 provides the catalog. **A widget is one folder**, so more can be added without core changes.

**Online store → Menus** (CR-03): the main menu holds the **product categories at any depth** (from Phase 07) plus your own links at any depth; a **mega menu** on computers and a **tap-through drawer** on phones. A two-level footer menu.

**Online store → Media**: the store's image library in its own S3, with alt text and "used in"; images still in use can't be deleted.

**Forms**: the contact form saves messages and emails them to the store (store SMTP when active); the newsletter form saves sign-ups with consent. Forms → Messages and Forms → Subscribers (CSV export).

**Security**: no code from stores anywhere; rich text cleaned by HTMLPurifier; drafts never public; forms protected against CSRF, bots and floods; video and map frames only where a page needs them.

## 2. Files

### New
**Backend** (`src/`)
- `Cms/`: `PageService`, `PageContent`, `PageTemplates`, `RedirectService`, `MediaUsage`, `RichText`, `VideoUrl`
- `Cms/Fields/`: `FieldValidator`, `FieldContext`
- `Cms/Widgets/`: `WidgetRegistry`, `WidgetDefinition`
- `Cms/Menu/`: `MenuService`, `MenuSource`, `MenuCache`, `SampleCategories`
- `Cms/Forms/`: `FormSubmissionService`, `FormGuard`, `FormInboxService`
- `Cms/Render/`: `PageRenderer`, `CatalogFeed`, `NoCatalogFeed`
- `Controller/Api/V1/Admin/`: `PagesController`, `WidgetsController`, `MenusController`, `RedirectsController`, `MediaController`, `FormsController`
- `Controller/Storefront/`: `PagesController`, `PagePreviewController`, `FormsController`
- `Mailer/`: `FormMailer`, `StoreTransport`
- `Model/Table/`: `Pages`, `PageVersions`, `Menus`, `MenuItems`, `Redirects`, `MediaUsages`, `ContactMessages`, `NewsletterSubscribers`

**Tenant migrations** (`config/Migrations/Tenant/`): `20261204120000_CreatePages`, `…120100_CreateMenus`, `…120200_CreateRedirects`, `…120300_CreateMediaLibrary`, `…120400_CreateFormSubmissions`

**Storefront**
- `storefront/widgets/<type>/{widget.json, template.php}` × 26
- `storefront/shared/templates/Storefront/page.php`
- `storefront/shared/templates/element/`: `sf_drill_menu`, `sf_footer_menu`, `widget_products`, `widget_category_card`
- `storefront/shared/styles/_widgets.scss`, `_menus.scss`
- `frontend/src/storefront/`: `mega-menu.ts`, `drill-menu.ts`, `countdown.ts`

**Email templates**: `templates/email/{html,text}/form_contact_message.php`

**Admin SPA** (`frontend/src/`)
- `modules/cms/`: `api.ts`, `builder.ts`, `menuTree.ts`, `format.ts`, `widgetSummary.ts`, `PagesPage`, `PageEditor`, `LazyPageEditor`, `BuilderCanvas`, `SettingsPanel`, `FieldInput`, `RichTextEditor`, `PageDialogs`, `MediaLibrary`, `MediaPage`, `MenusPage`, `RedirectsPage`, `FormsPages`
- `shared/ui/Modal.tsx`

**Tests**
- `tests/TestCase/Cms/`: `FieldValidatorTest`, `WidgetRegistryTest`, `PageContentTest`
- `tests/TestCase/Controller/Api/V1/Admin/`: `PagesApiTest`, `MenusApiTest`, `MediaApiTest`, `RedirectsApiTest`
- `tests/TestCase/Controller/Storefront/`: `CmsPagesTest`, `FormsTest`
- `tests/TestSuite/CmsTestTrait.php`
- `frontend/src/modules/cms/`: `builder.test.ts`, `CmsScreens.test.tsx`

**Docs**: `docs/CMS.md`, `docs/IMPLEMENTATION/PHASE_06_{PLAN, PLANNING_LOG, IMPLEMENTATION_LOG, RECORD}.md`

### Changed
- `src/Auth/Permission.php` (7 permissions), `src/Application.php` (DI), `config/routes.php` (37 admin routes, 4 storefront routes, CSRF skip for the two form posts), `config/app.php` (form rate limits, `storefront_menus` cache)
- `src/Auth/AuthNotifier.php` (uses `StoreTransport`), `src/Settings/DashboardService.php` (checklist), `src/Controller/Api/V1/Admin/SettingsController.php` (history), `src/Controller/Api/V1/AuthenticatedApiController.php` (`respondPage` extra meta)
- `src/Storefront/Design/StorefrontAssetService.php` (media library), `LayoutSettingsValidator.php` (`validUrl` public), `src/Storefront/StorefrontRenderer.php` (menus), `StorefrontPage.php`
- `src/Controller/Storefront/StorefrontController.php` (`renderCmsPage`, `redirectTo`, cookies, frames), `HomeController.php` (builder home, redirects)
- `src/View/StorefrontView.php` (`widget()`)
- Storefront: `sf_head`, `sf_nav_links` (mega menu), `sf_mobile_menu` (drill-down), `_base.scss`, both layouts' `header.php` / `footer.php`, `frontend/src/storefront/main.ts`
- Admin: `app/routes.tsx`, `app/navigation.ts`, `modules/auth/api.ts`
- Tests: `TestTenants`, `TenantAuthSchemaTest`, `SettingsApiTest`, `tests/bootstrap.php`
- `composer.json` / `composer.lock` (HTMLPurifier), `frontend/package.json` / `package-lock.json` (dnd-kit, TipTap)
- Docs: API_STANDARDS, SECURITY, DATABASE_DESIGN, DATABASE_RELATIONSHIPS, AUTH_ARCHITECTURE, TESTING_STRATEGY, DEPENDENCIES, DEPLOYMENT, STOREFRONT, STOREFRONT_DESIGN, ARCHITECTURE, README, CHANGE_REQUESTS (CR-03), PHASE_07 brief (CR-03 note), PHASE_TRACKER

## 3. Migrations and schema

Five tenant migrations ([DATABASE_DESIGN.md §9](../DATABASE_DESIGN.md)): `pages`, `page_versions`, `menus`, `menu_items`, `redirects`, `media_usages`, `contact_messages`, `newsletter_subscribers`; `storefront_assets` gains `alt_text`, `title` and an index. Migrate → rollback → migrate is tested. Applied locally to alpha, beta, gamma and delta.

## 4. APIs and permissions

- **Admin API** ([API_STANDARDS.md §13](../API_STANDARDS.md)): pages (list, create, home, get, save, discard, duplicate, publish / schedule, unpublish, archive, restore, versions, load, rollback, cancel), widgets, menus, redirects, media, forms (messages, subscribers, CSV export).
- **Storefront HTML**: `/pages/{slug}`, `/__pages/preview/{uuid}`, `POST /forms/contact`, `POST /forms/newsletter`; redirects before the 404.
- **Permissions**: `pages.view`, `pages.manage`, `pages.publish`, `media.view`, `media.manage`, `forms.view`, `forms.manage` (Super Admin has them; grantable to any role).

## 5. Frontend

- **Admin**: Online store → Design, **Pages**, **Menus**, **Media**; **Forms** → Messages, Subscribers. The page builder loads as its own chunk.
- **Storefront**: CMS pages in both layouts and all themes; mega menu, phone drill-down, footer menu; countdowns and the hero slider via the storefront script; everything works without JavaScript.

## 6. Tests and exact results (2026-12-04, local)

**Backend**
- `REQUIRE_TENANT_DB_TESTS=1 vendor/bin/phpunit`: **OK (380 tests, 3482 assertions)**. Before Phase 06: 322 / 2273 (58 new tests).
- PHPStan (level 8): no errors. PHPCS: clean.

**Frontend**
- vitest: **64 passed** (19 new). `tsc -b` clean, oxlint clean, `npm run build` OK.

**Secrets check** on the staged files: clean.

**Manual check through Apache on gamma** (details in the implementation log)
- Built and published a home page and an About page, a four-level main menu with the categories item and a footer menu; submitted the contact form like a browser; screenshots at 500 and 1280 px. Three layout problems found in the screenshots were fixed and re-checked.
- Not checked in a real browser: the admin builder screens (covered by frontend tests).

## 7. Acceptance criteria (phase brief §2)

| Criterion | Evidence |
|---|---|
| Admin can create, preview, save and publish a page | `PagesApiTest::testCreatePreviewSaveAndPublishAPage`; frontend builder tests; gamma check |
| Public route displays only published versions | same test (404 before publish, draft changes invisible), scheduling and archive tests, `CmsPagesTest` |
| Widget configuration validates against its schema | `FieldValidatorTest`, `PageContentTest`, `WidgetRegistryTest`, `PagesApiTest::testValidationErrorsNameTheWidget` |
| Page revision and rollback behaviour is tested | `PagesApiTest::testVersionsRollbackAndLoadIntoTheEditor`, `testStaleRevisionsAreRefused`, scheduling / cancel tests |
| Layout persists across sessions and is tenant-isolated | drafts in the tenant database with revisions; `PagesApiTest::testStoresAreIsolated`, menu and media isolation checks |

## 8. Outstanding issues, limitations, deferred items

**Plan deviations** (details in the implementation log):
- Each widget is one folder (`storefront/widgets/<type>/`) instead of a template in the shared element folder.
- Page templates are one shared list, not a list per layout manifest.
- `media_usages` records page usage only; design usage is read from the design tables.
- The storefront forms use `FormGuard`'s CSRF cookie + token instead of Cake's CSRF middleware (friendlier when a token expires).
- The Design screen keeps its own logo / favicon upload (those images appear in Media with their kind).
- Unpublish works for every page, not only the home page.

**Limitations**
- Product, category and review widgets and the "Product categories" menu item show nothing publicly until Phase 07 implements `CatalogFeed` and `CategoryMenuSource`.
- Images are served as uploaded (no resized variants).
- Newsletter: single opt-in; confirmation emails, unsubscribe links and campaigns are Phase 20.
- Sitemap, robots and structured data: Phase 20.
- The builder canvas is a structural editor with summaries next to a live preview (P6-D6), not a pixel-perfect canvas.
- The admin builder was not tried in a real browser here.

**Things to know**
- Gamma keeps the pages, menus and the test message created during the manual check.
- After deploying: `bin/cake tenant migrate --all`; writable `tmp/htmlpurifier/` and `tmp/cache/storefront/`.
- Don't run two PHPUnit processes at once (shared test databases).

## 9. What Phase 07 can rely on

- `App\Cms\Render\CatalogFeed` (products, categories, reviews) and `WidgetRegistry(null, ['products'])` to switch the product widgets on.
- `App\Cms\Menu\MenuSource` + `MenuService` `$sources['categories']`; `MenuCache::clear()` when categories change; `category` / `product` menu link kinds to add (CR-03 note in the Phase 07 brief).
- The media library (`storefront_assets` kind `image`, `StorefrontAssetService::info()`) for product images.

## 10. Confirmation

Only Phase 06 was implemented (with CR-03's menu engine, as agreed). No later phase was started. Approved by the user on 2026-12-04. Committed in `e879a8c`; the user pushes.
