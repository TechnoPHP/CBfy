# Phase 06 — Implementation Log

Running record of Phase 06 (CMS & visual page builder). Plan: [PHASE_06_PLAN.md](PHASE_06_PLAN.md) (approved 2026-12-04, "approved"). Decisions: [PHASE_06_PLANNING_LOG.md](PHASE_06_PLANNING_LOG.md).

## Step 1: dependencies, permissions, migrations, tables (2026-12-04)

- **Dependencies** (P6-D4):
  - composer `ezyang/htmlpurifier` **v4.19.1** (LGPL-2.1-or-later)
  - npm `@dnd-kit/core` 6.3.1, `@dnd-kit/sortable` 10.0.0, `@dnd-kit/utilities` 3.2.2 (MIT)
  - npm `@tiptap/react`, `@tiptap/core`, `@tiptap/pm`, `@tiptap/starter-kit` 3.35.1 (MIT). StarterKit 3 already contains Link and Underline, so no separate extension packages.
- **Permissions** (`App\Auth\Permission`, P6-D14): `pages.view`, `pages.manage`, `pages.publish`, `media.view`, `media.manage`, `forms.view`, `forms.manage`. None is reserved; Super Admin has all of them automatically.
- **Tenant migrations** (`config/Migrations/Tenant/`):

| Migration | Tables |
|---|---|
| `20261204120000_CreatePages` | `pages` (draft + lifecycle; `is_home` 1/NULL unique; `slug` unique, NULL for home), `page_versions` (append-only; FK to `pages` cascade; index `page_id, go_live_at`) |
| `20261204120100_CreateMenus` | `menus` (`location` header/footer unique), `menu_items` (adjacency tree, no depth limit; FKs to menu and parent, cascade) |
| `20261204120200_CreateRedirects` | `redirects` (`from_path` unique) |
| `20261204120300_CreateMediaLibrary` | `storefront_assets` + `alt_text`, `title`, index `kind, id`; `media_usages` (PK media/owner) |
| `20261204120400_CreateFormSubmissions` | `contact_messages`, `newsletter_subscribers` (`email` unique) |

- **Tables**: `PagesTable`, `PageVersionsTable`, `MenusTable`, `MenuItemsTable`, `RedirectsTable`, `MediaUsagesTable`, `ContactMessagesTable`, `NewsletterSubscribersTable` (all `TenantAwareTable`).
- **Tests**: `TenantAuthSchemaTest::TABLES` and `TestTenants::truncateAuthTables` list the new tables. `TenantAuthSchemaTest` (migrate → rollback → migrate): **OK**.
- **Deviation from plan §11**: `media_usages` records page drafts and page versions only. Design usage keeps being read from the design tables directly (as in Phase 05), so the design code doesn't need to change.

## Step 2: fields, rich text, widget registry (2026-12-04)

- **`App\Cms\Fields\FieldValidator`**: the widget field types of plan §4 (text, richtext, select, boolean, integer, link, media, media_list, theme_color, video, datetime, email, items, product_source). `validate()` (missing fields get defaults, unknown fields refused, errors keyed by path), `resolve()` (render: invalid stored values fall back to defaults), `references()` (media ids, page uuids), `schemaProblems()` (manifest check, including defaults).
  - Layout settings keep `LayoutSettingsValidator` (Phase 05). The shared rule for URLs is reused (`LayoutSettingsValidator::validUrl` made public); widgets also accept `mailto:` and `tel:` links.
- **`App\Cms\RichText`**: HTMLPurifier with the TipTap toolbar allowlist (p, br, h2–h4, strong/b, em/i, u, s, a[href|target], ul, ol, li, blockquote, hr); schemes https/mailto/tel + relative; `target=_blank` gets `rel="noopener noreferrer"`; cache in `tmp/htmlpurifier`.
- **`App\Cms\VideoUrl`**: YouTube (watch, youtu.be, shorts, embed, live) and Vimeo links → provider + id; embeds built as `youtube-nocookie.com` / `player.vimeo.com`.
- **Widget registry** (`App\Cms\Widgets\WidgetRegistry`, `WidgetDefinition`): **each widget is one folder** `storefront/widgets/<type>/` with `widget.json` + `template.php` (plan §4 said the template would live in the shared element folder; one folder per widget is simpler to add and review). Layout overrides: `storefront/layouts/<code>/templates/element/widget/<type>.php`. Broken widgets are skipped and reported; extra roots via `Configure Storefront.widgetPaths`.
- **26 widgets** (generated manifests, hand-written templates): heading, rich_text, image, gallery, video, image_text, button, spacer, divider, hero, promo_banner, countdown, testimonials, logos, faq, call_to_action, social_links, map, contact_form, newsletter, product_grid, product_highlights, product_carousel, category_grid, category_carousel, reviews.
- **`App\Cms\PageContent`**: sections → columns → widgets, limits (60 sections, 4 columns, 40 widgets per column, 400 per page, 512 KB), unique ids, section settings (width, background color, background image, shade, padding, vertical alignment), per-device column widths and `hidden_on`.

## Step 3: services and admin APIs (2026-12-04)

- **`PageService`**: list (state filter: draft / published / changes / scheduled / archived; search), get, home (created and seeded from the live layout's hero + a "featured products" widget), create, save (revision lock), discard, duplicate (new ids, free slug), publish (now or scheduled), unpublish, cancelSchedule, archive (gone / redirect), restore (as an unpublished draft), versions, loadVersion, rollback; storefront lookups `publicBySlug`, `publicHome`, `preview`, `livePaths`, `liveFormWidget`.
  - **Live version rule**: per page, the version with the latest passed `go_live_at` (ties: highest number), skipping cancelled ones. A scheduled version can be cancelled before it goes live: **migration change** `page_versions.cancelled_at` / `cancelled_by` (the only fields ever written after insert).
  - **Unpublish markers**: unpublishing (and restoring from the archive) adds a version with `source = unpublish` and no content. Unpublish works for every page, not only the home page.
- **`RedirectService`**: manual CRUD (no loops, no chains, reserved paths `/admin`, `/api`, `/__design`, `/__pages`, `/forms`, `/build`), `pageMoved()` (automatic 301, flattens chains), `pathTaken()` (a published page wins over a redirect from its own path).
- **`MenuService`** (CR-03): header (any depth, "Product categories" source) and footer (2 levels); whole-tree PUT; render hides links to pages that aren't live, expands sources (`MenuSource` interface; none registered until Phase 07; `SampleCategories` in staff previews only), caps at 8 levels / 1,000 links; cache `storefront_menus` (cleared on menu save and page publish/unpublish/archive/restore).
- **Media library**: `StorefrontAssetService` gains kind `image` (`storefront/media/`), `library()` with search and "used in", `update()` (alt text, title), `info()` (URL, alt, size), and the P6-D11 delete rule (`MediaUsage`): blocked while a page draft / live / scheduled version or the design uses it; only old versions → 409 `old_versions` until `?confirm=old_versions`.
- **Forms**: `FormSubmissionService` (contact + newsletter; only widgets on a LIVE page; published settings only), `FormGuard` (own HttpOnly SameSite=Lax cookie + HMAC token, ≥ 3 s, ≤ 1 day, honeypot), `FormInboxService` (messages, subscribers, CSV export with BOM and formula neutralising, audited). Mail through the new `App\Mailer\StoreTransport` (store SMTP rule P4-D5, now shared with `AuthNotifier`) and `FormMailer`.
  - **Change from plan §10**: CSRF for the two storefront form posts is `FormGuard`'s double-submit cookie instead of Cake's CSRF middleware (`skipCheckCallback` for exactly `POST /forms/contact|newsletter`), so a visitor with an expired token gets the page back with a message rather than a bare 403.
- **Rate limits** (`config/app.php` `Auth.limits`): `form_ip` 5 / 10 min, `form_store` 200 / hour.
- **Admin controllers** (`/api/v1/admin`): `Pages`, `Widgets`, `Menus`, `Redirects`, `Media`, `Forms`; 37 routes with `_permission`. `respondPage()` gained optional extra meta.

## Step 4: storefront (2026-12-04)

- **Routes**: `/pages/{slug}`, `/__pages/preview/{uuid}` (staff, `pages.view`), `POST /forms/contact`, `POST /forms/newsletter`; the catch-all checks redirects before the 404.
- **Controllers**: `HomeController` (builder home once published, also in design previews), `PagesController` (live / 410 / redirect), `PagePreviewController`, `FormsController` (303 on success, page again with 422 on problems); `StorefrontController::renderCmsPage()` (form cookie, `no-store` with forms, frames, title / description / `og:*`), `redirectTo()`.
- **Templates**: shared `Storefront/page.php` (page templates default / full_width / landing), elements `sf_nav_links` (mega menu), `sf_drill_menu` + `sf_mobile_menu` (phone drill-down), `sf_footer_menu`, `widget_products`, `widget_category_card`; both layouts hide menus on landing pages and show the footer menu; `sf_head` gains Open Graph tags. Background images are `<img>` elements (the CSP forbids inline styles).
- **Styles**: `storefront/shared/styles/_widgets.scss`, `_menus.scss` (theme tokens only).
- **Script**: `frontend/src/storefront/` `mega-menu.ts`, `drill-menu.ts`, `countdown.ts`, Bootstrap carousel.
- **Layout of sections**: a section whose widgets are all waiting for data (products) is left out on the public storefront, so a home page seeded with "featured products" shows no empty band until Phase 07. "Full width" sections have no side padding and no gutters (edge to edge). Hero heights are clamped (`clamp()`), so very tall screens don't get a giant banner.
- **Plan §5 narrowed**: page templates are one shared list (`default`, `full_width`, `landing`) rather than a list per layout manifest; a layout can still override `Storefront/page.php`.
- **Settings → History** includes `page.%`, `menu.%`, `redirect.%`, `media.%` events. **Dashboard checklist**: "Build and publish your home page", "Set up your main menu" (`pages.view`).

## Step 5: admin SPA (2026-12-04)

- **Module** `frontend/src/modules/cms/`: `api.ts`; `builder.ts` (pure content operations, column presets, undo/redo with 50 steps, server-error → widget mapping); `menuTree.ts` (menus as a flat list with depths: move with sub-items, indent / outdent within the menu's depth limit, drag-and-drop to a valid depth).
- **Screens**:
  - `PagesPage` (states, search, "Build the home page", New page dialog with address suggestion, duplicate)
  - `PageEditor` (lazy-loaded chunk via `LazyPageEditor`): widget library with search, `BuilderCanvas` (dnd-kit sortable sections and widgets, library drag onto columns, keyboard drag, move / duplicate / delete buttons, mini-summaries, "After products" and "Needs attention" badges), `SettingsPanel` (fields from the schema, column presets, show on phone / tablet / desktop), live preview at Phone / Tablet / Desktop (Phase 05 `PreviewFrame`, refreshed by revision), Page settings, Publish / Schedule, Versions (preview, load, roll back, cancel schedule), Archive / Restore, Unpublish, Discard changes
  - **Autosave**: 1.5 s after a change, one save at a time, revision-locked; a payload the server refused (422) is not re-sent until it changes; 409 shows "Someone else changed this page" with Reload. After an autosave the local content is kept (the server's normalised copy would otherwise look like a new change).
  - `FieldInput` (all field types; `LinkInput`, `MediaInput` with the picker, `ItemsInput` repeater), `RichTextEditor` (TipTap StarterKit with headings 2–4, no code blocks, link protocols https / mailto / tel / relative)
  - `MediaLibrary` (`MediaGrid` with search, multi-upload and drag-and-drop files; `MediaPicker`; `MediaDetails` with alt text, "used in", delete with the old-versions confirmation), `MediaPage`
  - `MenusPage` (Main / Footer tabs, tree rows with drag handle and arrange buttons, "Add product categories", item dialog, "Use the automatic menu"), `RedirectsPage`, `FormsPages` (`MessagesPage`, `SubscribersPage` with CSV export)
- **Shared**: `shared/ui/Modal.tsx` (accessible modal). **Navigation**: Online store → Design, Pages, Menus, Media; Forms → Messages, Subscribers. **Routes**: `pages`, `pages/:uuid` (`home` resolves to the home page), `redirects`, `menus`, `media`, `forms/messages`, `forms/subscribers`.
- **Plan §13 narrowed**: the Design screen keeps its own logo / favicon upload (layout `asset` fields accept only logo / favicon kinds); those images are listed in Media with their kind.

## Step 6: checks, manual check, docs (2026-12-04)

- **Bugs found and fixed while testing**:
  - `media_list` counted duplicates before removing them (unit test).
  - Storefront form posts were refused (403) by Cake's CSRF middleware before `FormGuard` ran → `skipCheckCallback` for exactly the two form paths.
  - Autosave design (found in review before running): re-triggering while a save was in flight would have sent the same revision twice (409), and comparing with the server's normalised content would have saved in a loop → rewritten with derived "dirty" state.
  - A Python edit wrote raw control bytes into a regex in `PageService::validTitle()`; found by a byte scan, fixed, and every changed file scanned again.
  - Running PHPUnit twice at the same time breaks both runs (shared test tenant databases); noted in TESTING_STRATEGY.
- **Manual check through Apache on gamma** (signed in as `owner@gamma.test`; the password is in no file):
  - `bin/cake tenant migrate --all`: alpha, beta, gamma, delta migrated.
  - Created and published "About us" (rich text, image with text, testimonials, FAQ on a surface background, map, contact form) and the **home page** (seeded hero + featured products, plus promo banner, countdown, call to action, newsletter).
  - Main menu: "Product categories" + Shop → Gifts → For her → Under 500 (four levels) + About us + Our stores; footer menu Help → Delivery, Email us.
  - Public home: hero, mega menu with every level, countdown; no sample categories and no product section publicly. About: FAQ (`<details>`), address card (gamma has no Maps key, so `frame-src 'none'`), `Cache-Control: no-store` and the `sf_form` cookie.
  - Contact form submitted like a browser (cookie + token, after 4 s) → 303 to `?sent=…`; the message is in Forms → Messages (1 unread).
  - Screenshots `p6-home-500.png`, `p6-home-1280.png`, `p6-about-1280.png` in the scratchpad. They showed three layout problems, fixed and re-checked: an empty band where the product section is hidden, a too-tall hero on tall screens, and "Image with text" without an image leaving an empty half.
  - **Gamma keeps** the two pages (home v1, About v1), both menus and the test message.
  - **Not checked in a browser**: the admin builder screens (headless Chrome has no staff session); they are covered by the frontend tests.
- **Docs**: new [CMS.md](../CMS.md); updated API_STANDARDS §13, SECURITY §13, DATABASE_DESIGN §9, DATABASE_RELATIONSHIPS, AUTH_ARCHITECTURE §13, TESTING_STRATEGY §8, DEPENDENCIES, DEPLOYMENT §6, STOREFRONT (§2, §3, §5–§7), STOREFRONT_DESIGN (elements, §10), ARCHITECTURE §8, README.

### Final checks (2026-12-04)
- **Backend**: `REQUIRE_TENANT_DB_TESTS=1 vendor/bin/phpunit`: **OK (380 tests, 3482 assertions)**; PHPStan: no errors; PHPCS: clean.
- **Frontend**: vitest **64 passed** (19 new); `tsc -b` clean; oxlint clean; `npm run build` OK (`PageEditor` chunk 456 KB / 143 KB gzip, loaded only on the builder screen).
- **Secrets check** on the staged files: clean.

### Commit and approval (2026-12-04)
- User: "commit" → `e879a8c` (secrets check clean).
- User: "approve" → Phase 06 marked **Complete**. CI runs when the user pushes.
