# Phase 06 — Planning Log

Running record of Phase 06 (CMS & visual page builder) planning. No code until the plan is approved.

## 2026-12-04 — Start
- User: "start Phase 06". Phase 05 is complete and approved (`dd24ace`, approval docs `be3922b`).
- Read `docs/claude-spec/phases/PHASE_06_CMS_PAGE_BUILDER.md` in full. Scope:
  - pages: title, slug, content/layout, SEO title/description, featured media, template, status, schedule, archive and redirect
  - draft/published separation, revisions, preview, publication history
  - menus and menu items
  - a widget registry (schema, defaults, validation, renderer contract) and about 25 initial widgets
  - a React builder: widget library, canvas, settings panel; add / reorder / duplicate / delete; sections and columns; responsive preview; undo/redo
  - structured, validated JSON layout storage
- Security: no arbitrary PHP or unrestricted JavaScript; permitted rich text is sanitized; drafts are never publicly served.
- Acceptance:
  - admin can create, preview, save and publish a page
  - the public route shows only published versions
  - widget configuration validates against its schema
  - revision and rollback behaviour is tested
  - the layout persists across sessions and is tenant-isolated
- Dependency note: product widgets may use mock or disabled configuration until Phase 07; no duplicate product model.
- Master §8.6: structured configuration, drafts separate from published, public sees only published. Master §9: CMS content must be server-rendered for search engines; metadata, canonical URLs and redirects.

## Inspection (read-only)
- **Phase 05 patterns to reuse**:
  - draft → publish → append-only versions → rollback-as-new-version, with `revision` optimistic locking (`DesignService`)
  - staff-only previews (`StaffViewer`), the admin's `PreviewFrame` with Phone / Tablet / Desktop
  - `StorefrontController::renderPage` with CSP nonce, `noindex`, `no-store`, frame options
  - `StorefrontView` loads templates from the active layout, then `storefront/shared/templates/`
  - manifest-driven field validation (`LayoutSettingsValidator`: select, boolean, integer, text, url, asset, social_links)
  - `storefront_assets` + `StorefrontAssetService`: content-based image checks, the store's own S3 (Addendum A), 409 `MEDIA_STORAGE_NOT_CONFIGURED`, "in use" delete guard
- **Navigation today**: `StorefrontRenderer` builds `[Home]` plus "Our stores". Phase 05 said Phase 06 menus replace it.
- **Home page today**: each layout's `templates/Storefront/home.php` renders the hero from the layout settings, then `sf_products` (sample content in previews only).
- **Routes**: `/`, `/__design/preview`, `/stores`, then `/*` → the layout's 404. `/pages/*` is free since the Phase 05 removal of the CakePHP welcome page.
- **Mail**: `AuthNotifier` already sends through the store's SMTP when it is enabled and tested (P4-D5), else the platform transport. Reusable for contact-form notifications.
- **Rate limiting**: `App\Auth\RateLimiter` (cache-backed buckets) is reusable for form spam protection.
- **Integrations**: `google_maps` exists (map widget); `storage` is the store's own S3.
- **Frontend**: React 19, react-router 7, Bootstrap 5.3; no drag-and-drop or rich-text library yet.
- **PHP**: no HTML sanitizer installed.
- **No job runner / cron** in the app. Scheduled publishing must therefore work without one.

## User decisions (2026-12-04)
| ID | Question | Decision |
|---|---|---|
| P6-D1 | Is the home page built with the builder? | **Yes.** Home becomes a builder page, seeded from today's hero + product area. The layout still draws the header and footer. |
| P6-D2 | Do the contact form and newsletter work now? | **Working now.** Contact messages are saved and emailed to the store (store SMTP), with a simple admin inbox. Newsletter sign-ups are saved with consent and exportable as CSV. Spam protection: honeypot + rate limit. Campaigns stay in Phase 20. |
| P6-D3 | How do admins pick images? | **Media library** on the store's own S3: upload once, alt text, reuse in any widget (and later for products). Images in use can't be deleted. |
| P6-D4 | Which libraries? | **dnd-kit** (accessible drag-and-drop), **TipTap** (rich-text editor), **HTMLPurifier** (server-side cleaning of every rich-text field). |

## Plan written (2026-12-04)
- [PHASE_06_PLAN.md](PHASE_06_PLAN.md), with decisions P6-D1 … P6-D4 and defaults P6-D5 … P6-D12 (plan §14) awaiting approval.

## Change request: main menu from product categories (2026-12-04)
- User: "The main menu of the ecommerce storefront website will be created with the product catagories n number of levels. Check with me if you dont get this"
- Recorded as **CR-03** in [CHANGE_REQUESTS.md](CHANGE_REQUESTS.md). Clarified with the user:

| ID | Question | Decision |
|---|---|---|
| P6-D15 | How is the main menu built? | **Categories automatically + extra links**: the main menu follows the category tree (new categories appear by themselves; a category can be hidden from the menu); the admin adds extra links (pages, URLs) and reorders top-level items. |
| P6-D16 | How does it look on desktop? | **Mega menu**: level 2 as column headings, level 3+ as indented lists. Phones: a level-by-level drawer. |
| P6-D17 | Phase 06 or 07? | **Build the n-level menu now**: Phase 06 builds the engine and display for any depth; the category source plugs in during Phase 07 with no rework. |

- Plan updated: §1, §7 (rewritten), §11 `menu_items`, §13 `MenusPage`, §14 P6-D9, §15, §20. The previous two-level limit now applies to the footer menu only.
- Phase 07 brief annotated (category "show in menu" flag, order, `CategoryMenuSource`).
