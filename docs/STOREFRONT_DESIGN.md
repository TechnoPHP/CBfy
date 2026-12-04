# Storefront Design: Layouts & Themes

Status: **Implemented in Phase 05** (2026-12-04).
- Plan: [IMPLEMENTATION/PHASE_05_PLAN.md](IMPLEMENTATION/PHASE_05_PLAN.md)
- Decisions P5-D1 … P5-D7: [IMPLEMENTATION/PHASE_05_PLANNING_LOG.md](IMPLEMENTATION/PHASE_05_PLANNING_LOG.md)
- How pages are served: [STOREFRONT.md](STOREFRONT.md)

## 1. Two separate ideas

| | **Layout** | **Theme** |
|---|---|---|
| What it is | A complete page **structure**: templates, header/footer/navigation structure, home-page sections, responsive behaviour | A **color combination** with matching fonts |
| Who makes it | Platform only (code in `storefront/layouts/<code>/`, shipped with deployments) | Platform themes (`storefront/themes/<code>.json`) **plus** each store's own custom themes (`store_themes` table) |
| Starter set | `classic`, `minimal` | `daylight`, `midnight`, `terracotta`, `meadow` |

**Combining them:**
- Any theme works with any layout, because every layout styles itself only with the **shared color contract** (§2).
- A layout may limit which themes suit it, or ship themes of its own (decision P5-D5).

**The store's design** is what gets published: layout + that layout's settings + the theme's colors.
- Changes go to a **draft**.
- **Publish** makes the draft a numbered version.
- **Rollback** publishes a copy of an old version.

## 2. The shared color contract (`App\Storefront\Design\ThemeTokens`)

A theme is a set of named **tokens**:

| Group | Tokens |
|---|---|
| Colors (`#rrggbb`) | `primary`, `on_primary`, `secondary`, `on_secondary`, `accent`, `background`, `surface`, `text`, `muted_text`, `border`, `link`, `header_bg`, `header_text`, `footer_bg`, `footer_text`, `announcement_bg`, `announcement_text`, `success`, `danger` |
| Fonts | `heading_font`, `body_font` (codes from a curated list of **system font stacks**: no external font services), `base_size` (14–18 px), `heading_weight` (400–800) |

**Fallbacks:**
- Some tokens have a **fallback**, used when a theme doesn't set them: `link` → `primary`, `header_bg` → `background`, `footer_bg` → `secondary`, and so on.
- Fonts have defaults.

**On the page:**
- The server writes the tokens as CSS custom properties (`--sf-primary`, `--sf-primary-rgb`, …) in one nonce-protected `<style>` block.
- Every value has been validated before it reaches the page.
- `storefront/shared/styles/_base.scss` maps them onto Bootstrap's CSS variables.
- Layouts must never hard-code a theme color.

**Readability:**
- `ThemeTokens::contrastWarnings()` checks nine text/background pairs against WCAG AA (4.5:1).
- The admin editor warns but doesn't block.
- Platform themes must pass; a test enforces it.

**Adding a token later:**
1. Add it to `ThemeTokens::definitions()` with a `fallback` (or `default`).
2. Use `--sf-<token>` in the layouts.

Existing themes and stored custom themes keep working without changes.

## 3. Adding a theme

1. Create `storefront/themes/<code>.json` with `code`, `name`, `description` and `tokens`. The code must match the file name and be lower case. Example: `storefront/themes/meadow.json`.
2. Every color without a fallback is required.
3. Run `vendor/bin/phpunit tests/TestCase/Storefront/DesignCatalogTest.php`. It checks the file and its readability.

**Layout-only theme**: put the file in `storefront/layouts/<layout>/themes/`. Only that layout offers it.

## 4. Adding a layout

Create `storefront/layouts/<code>/` containing:

| File | Purpose |
|---|---|
| `layout.json` | manifest (below) |
| `templates/layout/default.php` | page frame: `<head>` via `sf_head`, admin bar, header, `<main id="sf-main">`, footer, `sf_scripts` |
| `templates/Storefront/home.php`, `not_found.php`, `maintenance.php` | the pages (all four templates are required) |
| `templates/element/*.php` | the layout's own elements (header, footer, …) |
| `styles/layout.scss` | `@use '../../../shared/styles/base';` then layout styles using only `--sf-*` tokens |

**Shared elements** (`storefront/shared/templates/element/`), available to every layout:

| Element | Shows |
|---|---|
| `sf_head` | the `<head>` content |
| `sf_admin_bar` | the preview / maintenance bar for admins |
| `sf_announcement` | the announcement bar |
| `sf_brand` | logo or store name |
| `sf_nav_links` | the navigation links |
| `sf_menu_toggle`, `sf_mobile_menu` | the phone menu (drawer or drop-down) |
| `sf_products` | sample products, in previews only |
| `sf_social` | social links |
| `sf_address` | the business address |
| `sf_nav_links` | the main menu (Phase 06: mega menu for items with sub-items) |
| `sf_drill_menu` | the phone menu as a level-by-level drill-down (Phase 06) |
| `sf_footer_menu` | the footer menu (Phase 06) |
| `widget_products`, `widget_category_card` | cards used by the product / category widgets (Phase 06) |
| `sf_scripts` | the storefront script |

**Manifest** (`layout.json`):
```json
{
  "code": "classic", "name": "Classic", "version": "1.0.0",
  "description": "…", "features": ["Logo left, navigation bar below the header", "…"],
  "themes": { "allow": "all" },                 // or ["daylight", "meadow"]
  "settings": {
    "hero": { "label": "Home page hero", "fields": {
      "heading": { "type": "text", "label": "Heading", "max": 80, "default": "Welcome" }
    } }
  }
}
```

**Field types** (a fixed list; anything else makes the manifest invalid):

| Type | Rule |
|---|---|
| `select` | `options` |
| `boolean` | |
| `integer` | `min` and `max` |
| `text` | `max`, optional `multiline`; escaped on output |
| `url` | `https://…` or a site-relative `/path` |
| `asset` | `kind` `logo` or `favicon`; an uploaded image |
| `social_links` | known networks, `https` only |

Every field needs a `default` that passes its own validation.

**Conventions** used by the shared code: groups `brand` (`logo`, `logo_width`, `favicon`), `header`, `navigation`, `hero`, `layout` (`page_width`, `spacing`, `corners`), `responsive` (`mobile_menu`, `products_phone/tablet/desktop`) and `footer`.

**After adding the folder:**
- Vite picks up `styles/layout.scss` automatically (`frontend/vite.config.ts`). Run `npm run build`.
- `DesignCatalogTest` and `StorefrontTest::testEveryLayoutRendersResponsivelyWithEveryTheme` check the new layout with every theme.

**Behaviour:**
- A layout with an invalid manifest or missing templates is **skipped and reported** (`DesignCatalog::problems()`). It is never offered.
- **Removing a layout**: first stop offering it (deprecate), and only delete its folder when no store's live version uses it.
  - A live version whose layout is missing falls back to the default design, with a warning in the log.
  - Rolling back to such a version is refused.
- **Changing a manifest**: stored settings are re-validated on load. New fields get their defaults; removed or now-invalid values fall back to the default.

## 5. Tenant data

| Table | Holds |
|---|---|
| `design_drafts` | the store's draft: layout, `layout_settings` **keyed by layout** (switching keeps each layout's settings), theme reference, `tokens`, `revision` (a stale save or publish → 409) |
| `design_publications` | versions, never updated: layout + version, that layout's settings, theme reference and name, a **snapshot of the tokens**, `source` (`publish` / `rollback`), `rolled_back_from`, note, who and when. The highest `version_no` is live. |
| `store_themes` | custom themes: name, `base_theme_code`, tokens |
| `storefront_assets` | logo and favicon: path **relative to `<store uuid>/`**, type, size, dimensions, sha256 |

**Snapshots:**
- Because publications snapshot the colors, editing or deleting a custom theme, or a platform theme changing in a deployment, never changes the live store.
- A custom theme used by the **draft** updates the draft when it is edited.

**Rollback** does not touch the draft. Unpublished work stays as it was.

**Stores created from a template:** Onboarding clones a template store's database and folder, so the template's design is inherited. That is intended. Asset paths are relative, so they stay valid.

## 6. Permissions

All three are grantable by the Super Admin; Super Admin always has them.

| Permission | Allows |
|---|---|
| `design.view` | see layouts, themes, the draft and history; preview the draft, old versions and any layout × theme |
| `design.manage` | change the draft; create, edit and delete custom themes; upload and delete logo/favicon |
| `design.publish` | publish (switch layout and/or theme) and roll back |

## 7. Previews (for choosing)

**Try-on preview**: `GET /__design/preview?layout=<code>&theme=platform:<code>|store:<uuid>|draft[&tokens=<json>][&page=not_found]`
- Rendered by the storefront itself, with the store's own name, logo and address plus **sample products** (labelled; never on the public storefront).
- `tokens` carries unsaved colors from the theme editor and is validated like a save.
- Needs a staff session with `design.view`: 401 without a session, 403 without the permission, 404 for an unknown or incompatible combination.
- Never writes anything.
- Responses are `noindex` and `no-store`, and embeddable **only by the store's own admin** (`frame-ancestors 'self'`).

**Draft / old version**:
- `/?preview=draft` and `/?preview_version=<n>` work only for a staff session with `design.view`. For anyone else the parameters are ignored and the live store is shown.
- The page carries a "Preview: not published" bar.

**Admin**: Online store → Design, with four tabs:
- **Layout**: live thumbnails, features, and a try-on at Phone / Tablet / Desktop with "Compare with live".
- **Theme (colors)**: mock-up cards, readability badge, Customize, and My themes.
- **Layout settings**: the form generated from the manifest, plus logo and favicon upload.
- **History**: Preview and Roll back.

Previews run in `<iframe sandbox="allow-same-origin">`: no scripts run inside them.

## 8. Logo and favicon uploads (decisions P5-D4, P5-D8, P5-D9)

- **Location**: `TenantStorage` → `<store uuid>/storefront/assets/<kind>-<random>.<ext>`.
- **Limits**: from the store's media settings (Phase 04): largest file, and allowed types (jpg, png, webp, gif; **never SVG**).
- **Type check**: the real type comes from the file content (`finfo` + `getimagesize`). A PHP or HTML file renamed to `.png` is refused.
- **Size**: at most 4000 × 4000 px. A favicon must be square and at least 32 px.
- **Delete**: refused (409) while the draft or any published version uses the image.
- **Location**: images go to the **store's own S3** (Settings → Integrations → Media storage, Addendum A).
- **Media storage not set up** → 409 `MEDIA_STORAGE_NOT_CONFIGURED`, "Set up media storage first". The logo field links to the settings, and `GET /design/assets` returns `meta.storage_ready: false`.

## 9. Security summary

- **Stores never upload code.** Layout code changes only by deployment. There are no custom CSS, HTML or JS fields.
- **Theme values**: hex colors, numbers, and fonts from a fixed list.
- **Text settings** are escaped in templates. **URLs** are `https` or site-relative.
- **Response headers**: the storefront sends a CSP with no inline scripts and a nonce for the single style block, plus `X-Frame-Options` and `nosniff` (see [STOREFRONT.md](STOREFRONT.md)).
- **Isolation**: everything is per store (tenant database). Another store's custom theme or image ids are not found.

## 10. Phase 06 and layouts

- **Page templates** (`default`, `full_width`, `landing`) are shared by every layout (`storefront/shared/templates/Storefront/page.php`). A layout may override the file. Layouts hide the main menu, the phone menu and the footer menu when `$landing` is true.
- **Widgets** render with their own templates (`storefront/widgets/<type>/template.php`). A layout may restyle any widget with `templates/element/widget/<type>.php` ([CMS.md](CMS.md) §2).
- **Widget colors** are theme color names, mapped by `storefront/shared/styles/_widgets.scss` to the `--sf-*` tokens (`.sf-bg-*`, `.sf-text-*`, `.sf-border-*`), so pages follow the theme in every layout.
- **Home page hero**: once a store publishes its builder home page, the layout's "Home page hero" settings are no longer used (the builder's hero widget replaces them). The home page is seeded from them the first time it is opened.
