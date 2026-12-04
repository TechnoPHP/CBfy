# Phase 05 — Implementation Plan: Layouts & Themes (storefront design)

**Status:** Approved by the user 2026-12-04 ("approved"). Implementation in progress.
**Brief:** [docs/claude-spec/phases/PHASE_05_THEMES.md](../claude-spec/phases/PHASE_05_THEMES.md)
**Decisions:** P5-D1 to P5-D7 in [PHASE_05_PLANNING_LOG.md](PHASE_05_PLANNING_LOG.md)

| ID | Decision |
|---|---|
| P5-D1 | The storefront is rendered as PHP (server-side) pages |
| P5-D2 | Platform code lives in this repo and every store can use all of it |
| P5-D4 | Logo and favicon are uploaded |
| P5-D5 | Themes are shared; a layout may limit which ones it allows |
| P5-D6 | Platform themes plus each store's own custom themes |
| P5-D7 | 2 layouts and 4 themes to start |

## 0. Two separate ideas (your definition)

| | **Layout** | **Theme** |
|---|---|---|
| What it is | A complete design **structure**: page templates, header, footer and navigation structure, home-page sections, responsive behaviour | A **color combination** (with matching fonts) applied to a layout |
| Who makes it | Platform only: code, shipped with deployments | Platform ready-made themes, **plus** each store's own custom themes |
| How the list grows | Add a folder `storefront/layouts/<code>/`; nothing else changes | Platform: add one file `storefront/themes/<code>.json`, no code. Store: "Save as my theme" in the admin |
| Starter set | **Classic**, **Minimal** | 4 original themes (working names: **Daylight**, **Midnight**, **Terracotta**, **Meadow**) |

- **Any theme works with any layout**, because every layout draws its colors only from one shared list of named colors (§3). Two layouts × four themes already gives eight looks, and each new theme or layout multiplies that.
- **A layout may limit** which themes suit it (e.g. "light themes only") or bring extra themes of its own (P5-D5).
- What a store **publishes** is its **design**: the chosen layout and its settings, plus the chosen theme's colors. Publishing switches both together, and history and rollback cover both.

## 1. What you get

**Store admin**: a new sidebar entry **Online store → Design**.
- **Layouts**: cards for Classic and Minimal with a live thumbnail (§1a), showing which is live.
- **Themes**:
  - color-swatch cards: the platform themes allowed for the selected layout, plus **My themes** (the store's own)
  - **Customize colors** opens a theme as a copy. The admin changes colors and fonts, sees a contrast warning when text would be hard to read, and saves it as a named **custom theme** (P5-D6).
  - Custom themes can be renamed and deleted.
- **Layout settings**: generated from the layout's own definition:
  - header: logo, logo width, sticky, announcement bar
  - footer: text, social links, show address
  - navigation style
  - page width and spacing
  - home-page hero: heading, text, button
  - mobile menu style, and items per row on phone, tablet and desktop
- **Draft → Preview → Publish**:
  - Every change goes into the store's **draft design** and leaves the live storefront untouched.
  - **Preview** opens the real storefront showing the draft, with a "Preview: not published" bar. It is visible only to admins who may view the design.
  - **Publish** makes the draft live as a numbered version.
- **History**: who published which layout and theme, and when, with **Preview** and **Roll back** for each version. A rollback publishes a copy of the old version as a new version.
- **Logo and favicon upload** (P5-D4).

**Public storefront** (store host `/`):
- The home page in the published layout and theme:
  - header with logo or store name
  - announcement bar
  - hero
  - placeholder areas for products (Phase 07) and pages (Phase 06)
  - footer with the primary address and contacts from Phase 04
- The layout's **404** and **maintenance** pages. Maintenance answers 503 with `Retry-After`, and a signed-in admin sees the store with a bar.
- A store that has never published sees Classic + Daylight with default settings.
- The CakePHP welcome page and `/pages/*` are removed.

## 1a. Previews for choosing a layout and theme (user request, 2026-12-04)

The admin should see what a choice looks like **before** choosing it, without touching the draft.

| Where | What the admin sees |
|---|---|
| **Layout cards** | A **live thumbnail**: the real storefront rendered in that layout, scaled down. It uses the store's own name, logo and address, the currently selected theme, and sample content. Below it, a short description and key features (e.g. "centred logo · sticky header · 4 products per row on desktop"). |
| **Theme cards** | A **mini mockup** drawn from the theme's colors and fonts: header bar, hero with button, a product card, body and link text, footer. These are more than color swatches. A badge shows whether the theme passes the readability (contrast) check. |
| **Try-on preview** | Clicking a layout or theme card opens a large preview of **that layout + that theme** together. It has **Phone / Tablet / Desktop** buttons (390, 820 and 1280 px wide) and a **"Compare with live"** toggle that shows the live design next to it. **Use this** puts the choice into the draft; **Close** changes nothing. |
| **Theme editor** | The preview updates as colors change (debounced), so the effect of each color is visible immediately. |
| **Draft preview** | Full storefront in a new tab, as planned (§8). |

**Sample content**: products (Phase 07) and pages (Phase 06) don't exist yet, so every preview fills the product and content areas with clearly labelled **sample** blocks (sample product cards drawn with CSS, sample text). This shows how a full store will look. Sample content appears **only in previews**, never on the public storefront.

**How it works**:
- Previews are rendered by the storefront itself through a staff-only route, `GET /__design/preview?layout=<code>&theme=<source:ref>[&tokens=draft]`. It needs a staff session with `design.view`. It reads nothing from the request except validated layout and theme codes. It never writes to the draft and is never public.
- The admin shows it in an `<iframe sandbox>` scaled to the device width. Thumbnails load lazily, one at a time.
- Preview responses send `X-Frame-Options: SAMEORIGIN` / CSP `frame-ancestors 'self'` (only the store's own admin may embed them), `noindex` and `no-store`. The public storefront sends `frame-ancestors 'none'`.
- No pre-made screenshots are needed, so a new layout or theme gets its preview automatically and previews always match the real code.

## 2. Reuse

| From | Reused for |
|---|---|
| Phase 02 | tenant resolution by host, store-state pages, tenant connection |
| Phase 03 | `Permission` catalog and role editor, `AuditLogger`, `_permission` routes, `AuthenticatedApiController`, `SessionStore` / `IdentityLoader` (recognise a signed-in admin for preview) |
| Phase 04 | `SettingsService` (name, locale, currency, open/maintenance), `AddressService` (footer), `TenantStorage` + storage limits (uploads), SPA navigation and form fields, `AuthTestCase` |

## 3. The shared color contract (what makes themes and layouts combine)

A **theme** is a JSON object of named **tokens**, validated against one platform schema, `storefront/theme-schema.json`:

| Group | Tokens |
|---|---|
| Colors | `primary`, `on_primary` (text on primary), `secondary`, `on_secondary`, `accent`, `background`, `surface`, `text`, `muted_text`, `border`, `link`, `header_bg`, `header_text`, `footer_bg`, `footer_text`, `announcement_bg`, `announcement_text`, `success`, `danger` |
| Fonts | `heading_font`, `body_font`, `base_size` (14–18 px), `heading_weight` |

- Every color is `#rrggbb`. Fonts come from a curated list of system font stacks: no external font services, nothing to license.
- Each layout's SCSS uses **only** these tokens, as CSS custom properties (`--sf-primary`, …). A layout never hard-codes a theme color. A test checks that every layout renders with every allowed theme.
- **New tokens** can be added later with a default, which derives from an existing token, e.g. a new `badge_bg` defaults to `accent`. Older themes keep working with no changes.
- **Contrast**: the editor warns when a text/background pair (e.g. `text` on `background`, `on_primary` on `primary`) is below WCAG AA (4.5:1). It does not block saving (§11.4). The four platform themes are tested to pass AA.

**Layout manifest**, `storefront/layouts/<code>/layout.json`:
- `code`, `name`, `version`, description, `features` (short list shown on the layout card)
- `themes`:
  - `allow`: `"all"` or a list of theme codes (P5-D5)
  - `extra`: optional themes shipped inside the layout folder
- the **layout settings schema**: groups, and for each field its type, default, label and constraints

**Field types a layout manifest may use** (a fixed list):

| Type | Rule |
|---|---|
| `select` | one of the listed values |
| `boolean` | |
| `integer` | within a range |
| `text` | max length; escaped on output |
| `url` | `https` or site-relative |
| `asset` | logo or favicon id |
| `social_links` | known networks with `https` URLs |

**Layout folder contents**:
- `templates/`: CakePHP views: layout, home, 404, maintenance and elements
- `styles/layout.scss`: built by the existing Vite build into `webroot/build/storefront/layouts/<code>.css`, on Bootstrap 5.3 SCSS

There is **no custom CSS, HTML or JavaScript anywhere** (brief §2 security). Theme tokens and layout settings are validated data. Layout code changes only through a deployment.

**Custom store themes and layout limits**: a custom theme remembers the platform theme it was based on. A layout that limits its themes accepts a custom theme only if its base theme is allowed.

## 4. Catalog services (`src/Storefront/Design/`)

| Class | Role |
|---|---|
| `LayoutRegistry` | finds and validates `storefront/layouts/*/layout.json`; a broken layout is not offered |
| `ThemeRegistry` | finds and validates `storefront/themes/*.json` and layout-bundled themes; resolves token defaults |
| `DesignCatalog` | a small interface over both registries, so the source can move later (e.g. themes managed by platform staff in Onboarding or the core database) without changing callers |
| `ThemeTokenValidator` | validates tokens; also computes contrast warnings |
| `LayoutSettingsValidator` | validates layout settings by field type |

Both registries cache their result. A test validates every shipped manifest and theme.

## 5. Tenant database (new migrations in `config/Migrations/Tenant`)

**`store_themes`**: the store's own custom themes (P5-D6).

| Column | Notes |
|---|---|
| `id`, `uuid` | |
| `name` | UNIQUE |
| `base_theme_code` | the platform theme it was copied from |
| `tokens` | JSON |
| `created_by` | staff id |
| `created`, `modified` | |

**`design_drafts`**: one row per store (the working design).

| Column | Notes |
|---|---|
| `layout_code` | |
| `layout_settings` | JSON **keyed by layout**, so switching layouts keeps the settings of each |
| `theme_source` | `platform` or `store` |
| `theme_ref` | theme code or store theme uuid |
| `tokens` | JSON, the colors being edited |
| `revision` | INT; a stale save or publish → 409 |
| `updated_by` | staff id |
| `modified` | |

**`design_publications`**: version history. Rows are never updated or deleted.

| Column | Notes |
|---|---|
| `version_no` | UNIQUE |
| `layout_code`, `layout_version` | |
| `layout_settings` | JSON, for that layout |
| `theme_source`, `theme_ref`, `theme_name` | |
| `tokens` | JSON **snapshot** |
| `source` | `publish` or `rollback` |
| `rolled_back_from` | version number, null if not a rollback |
| `note` | |
| `published_by` | staff id |
| `published_at` | |

The live design is the highest `version_no`. Because the tokens are a snapshot:
- editing or deleting a custom theme, or a platform theme changing in a deployment, never changes the live store silently
- rollback restores the exact old look

**`storefront_assets`**: logo and favicon.

| Column | Notes |
|---|---|
| `id` | |
| `kind` | `logo` or `favicon` |
| `path` | **relative** to the store folder, so stores cloned from a template stay valid |
| `content_type`, `bytes`, `width`, `height` | |
| `sha256` | |
| `original_name` | display only |
| `uploaded_by` | staff id |
| `created` | |

All are standalone tables with no foreign keys to staff, as in Phase 04. Migrate → rollback → migrate is tested. A store that Onboarding clones from a template store inherits the template's design (intended).

## 6. Services

**`DesignService`**:

| Method | Does |
|---|---|
| `library()` | layouts, platform themes allowed per layout, store themes, live version, draft status |
| `draft()` | the current draft; created from the live design or the defaults on first use |
| `saveDraft(actor, changes, revision)` | the layout choice, layout settings, theme choice and tokens; validated; 409 if stale; audit `design.draft_saved` with changed keys |
| `discardDraft(actor)` | resets the draft to the live design |
| `publish(actor, revision, note)` | in a transaction: re-validate (including the layout's theme limits), insert a publication, audit `design.published` |
| `history(page)` | publications, newest first |
| `rollback(actor, version, note)` | re-validates the old version against the current manifests; refused with a clear message if its layout was removed; new publication; audit `design.rolled_back` |
| `live()` | what the storefront renders |

**`StoreThemeService`**:
- create (from a platform theme, or from the draft's current colors), rename, update tokens, delete
- audited: `design.theme_created`, `…updated`, `…deleted`
- deleting a theme used by the draft is refused (409); published versions keep their snapshot

**`StorefrontAssetService`**:
- **Upload**:
  - size and type come from the Phase 04 storage limits: 10 MB; jpg, png, webp, gif; **never SVG**
  - the real type is checked from the file content (`finfo` + `getimagesize`)
  - maximum 4000 × 4000 px; a favicon must be square, at least 32 px
  - random file name under `<uuid>/storefront/assets/` through `TenantStorage`
- **Delete**: 409 while the draft or any publication uses the asset.

**`StorefrontRenderer`**:
- picks the live design or a preview (§8)
- builds the view variables: store profile, address, layout settings, tokens as CSS variables, asset URLs (CDN or short signed URL)

## 7. Storefront (P5-D1)

- **Routes**: `GET /` → `Storefront\HomeController`. Other unknown paths on a store host render the layout's 404. `/admin` and `/api` are unchanged.
- **Rendering**:
  - Cake templates from the live layout's folder
  - the layout CSS, then one inline `<style>` with the theme tokens (validated values only)
  - a small storefront JS bundle for the Bootstrap mobile menu
- **Headers**:
  - CSP with a nonce for that style block; images only from `self` and the CDN
  - `X-Content-Type-Options`, `Referrer-Policy`
  - preview and maintenance pages: `noindex` and `no-store`
- **SEO basics**: title, meta description, `lang` from the locale, canonical URL. Full SEO comes in Phase 20.
- Platform store states from Phase 02 (suspended, …) still win.

## 8. Permissions and preview

**Permissions** (grantable by the Super Admin; Super Admin always has them):

| Permission | Allows |
|---|---|
| `design.view` | see layouts, themes, the draft and history; **preview** the draft and old versions |
| `design.manage` | change the draft (layout, settings, theme, colors); create, edit and delete custom themes; upload and delete logo/favicon |
| `design.publish` | publish (switches layout and/or theme) and roll back |

**Preview**:
- `/?preview=draft` or `/?preview_version=<n>` take effect **only** with a valid staff session whose role has `design.view`. Otherwise they are ignored and the live store is shown, so a leaked link reveals nothing unpublished.
- Preview pages have a fixed "Preview: not published · Back to editor" bar, `noindex` and `no-store`.

## 9. APIs (store host, `/api/v1/admin`, staff session + CSRF, `_permission` on every route)

| Method | Path | Permission | Notes |
|---|---|---|---|
| GET | `/design` | `design.view` | library: layouts with their settings schemas and allowed themes, platform themes, store themes, live version |
| GET | `/design/draft` | `design.view` | draft + contrast warnings |
| PUT | `/design/draft` | `design.manage` | `{revision, layout_code?, layout_settings?, theme?: {source, ref}, tokens?}` → 200 · 422 · 409 |
| DELETE | `/design/draft` | `design.manage` | reset to live |
| POST | `/design/publish` | `design.publish` | `{revision, note?}` → 201 · 409 · 422 (e.g. theme not allowed for this layout) |
| GET | `/design/history` | `design.view` | paginated |
| POST | `/design/history/{version}/rollback` | `design.publish` | `{note?}` → 201 · 422 if the layout no longer exists |
| GET / POST | `/design/themes` | view / manage | store themes; POST `{name, from: {source, ref} \| "draft"}` |
| PATCH / DELETE | `/design/themes/{uuid}` | `design.manage` | rename / tokens; delete → 409 if the draft uses it |
| GET / POST | `/design/assets` | view / manage | multipart upload → 201 · 422 · 503 storage not configured |
| DELETE | `/design/assets/{id}` | `design.manage` | 409 while in use |

Changes are audited and also appear in Settings → History.

## 10. Admin SPA (`modules/design`)

| Screen | Contents |
|---|---|
| `DesignPage` | live design summary (layout + theme + version) and draft status; Preview, Publish (confirm dialog naming the layout and theme going live), Discard draft |
| `LayoutPicker` | layout cards with live scaled thumbnails, description and features (§1a) |
| `ThemePicker` | mini-mockup cards (platform + My themes) with a contrast badge, filtered by the layout's limits; Customize |
| `TryOnPreview` | large preview of a layout + theme; Phone / Tablet / Desktop; Compare with live; Use this / Close |
| `ThemeEditor` | color pickers per token group, a preview that updates as you edit, contrast warnings, font selects; Apply to draft / Save as my theme |
| `LayoutSettings` | tabs generated from the layout schema; logo/favicon picker with upload |
| `HistoryPage` | versions with Preview and Roll back (confirm) |

- **Read-only** without `design.manage`. Publish and Roll back are shown only with `design.publish`.
- A 409 shows "Someone else changed the draft; reload".
- Loading, error and empty states, accessible labels and a focused error summary, as in Phases 03–04.
- The dashboard checklist gains "Publish your store design".

## 11. Defaults I'll use unless you object

1. **Fonts** are part of a theme (colors + fonts). System font stacks only; no Google Fonts.
2. **No custom CSS/HTML/JS** for stores.
3. **History**: every published version is kept.
4. **Contrast**: below WCAG AA the editor warns but doesn't block. Platform themes must pass.
5. **Maintenance**: any signed-in admin sees the store with a bar; everyone else gets the 503 page.
6. **Images**: logo and favicon only. Hero and background images come with Phases 06–07.
7. **Responsive check**:
   - automated HTML tests for every layout × theme pair
   - my manual check of both layouts at phone, tablet and desktop widths, recorded in the log
   - no browser-testing dependency
8. **Permissions** are given automatically only to Super Admin.
9. **Theme names** (Daylight, Midnight, Terracotta, Meadow) are working names. Tell me if you want others.

## 12. Tests (acceptance mapping)

| Brief criterion | Tests |
|---|---|
| Store A can't see or activate B's configuration | two test stores: B's draft, themes, history and assets are invisible to A; A's session on B → 401; A's publish leaves B's storefront unchanged |
| Draft doesn't affect the live store | save a draft (layout, settings, colors) → storefront unchanged; editing a custom theme used by the live version → unchanged until publish |
| Preview and rollback | preview with `design.view` shows the draft; without a session or without the permission, the live store; preview of an old version; rollback → new version with the old layout and colors on the storefront |
| Invalid settings rejected | each field type and token: script in text is escaped; CSS injection in colors is refused; unknown layout, theme or field is refused; a theme not allowed for the layout is refused; out-of-range values are refused |
| Responsive | HTML assertions for every layout × theme; manual browser check |
| Layouts and themes combine | every layout renders with every allowed theme; adding a test-only theme file or layout folder appears in the library with no other change (extensibility test) |
| Choosing previews | `/__design/preview` renders any layout × allowed theme with sample content and the store's name; 401/403 without a staff session or `design.view`; invalid codes → 404; the draft is unchanged after previews; frame headers (SAMEORIGIN for previews, `none` for the public storefront); sample content never on the public storefront; frontend tests for thumbnails, mockups, device switch, compare and "Use this" |
| Permissions | each route with and without its permission |
| Uploads | file disguised as an image (PHP or HTML renamed `.png`), SVG, size, favicon square, path under `<uuid>/storefront/assets/`, no bucket → 503, in-use delete → 409 |

**Other**:
- concurrency (409)
- 404 and maintenance pages
- CSP and `noindex` headers
- migrate → rollback → migrate
- frontend tests: pickers, theme editor with contrast warning, save / 409 / read-only, publish confirmation, history and rollback
- all existing tests

## 13. Documentation

- New `docs/STOREFRONT_DESIGN.md`:
  - layouts vs themes
  - the color contract
  - manifest and theme file formats
  - **how to add a layout, a theme or a token**
  - draft, publish and rollback
  - security rules
- New `docs/STOREFRONT.md`: rendering decision P5-D1, routes, headers, store states.
- Updated:
  - API_STANDARDS §12
  - SECURITY §12
  - DATABASE_DESIGN §8
  - DATABASE_RELATIONSHIPS
  - AUTH_ARCHITECTURE
  - ARCHITECTURE §6
  - TESTING_STRATEGY
  - DEPLOYMENT
  - README
- Phase 05 log, record and tracker.

## 14. Dependencies

None new.

## 15. Risks and assumptions

- **Logo upload without a bucket**: it can only be tried for real once the S3 settings are added locally (Phase 04 note). Tests use the AWS mock.
- **Signed image URLs** expire after 15 minutes. That is fine for pages rendered per request; configure a CDN before adding full-page caching.
- **Removing a layout from the platform later**: stores using it keep rendering only while its code exists. The rule is to deprecate a layout (hide it from the library) before removing it. This is documented in `STOREFRONT_DESIGN.md`.
- **Platform-managed themes without a deployment** (managed in Onboarding, for example) aren't in scope. `DesignCatalog` keeps that change local.

## 16. Implementation order (after approval)

1. Permissions, migrations, tables (previews from §1a are built with the storefront in step 4 and the SPA in step 5)
2. Color contract, theme and layout registries, validators, the 4 themes and 2 layout manifests; unit tests
3. `DesignService`, `StoreThemeService` and `StorefrontAssetService`; APIs and HTTP tests
4. Storefront: controller, renderer, the 2 layouts (templates + SCSS), headers, preview, maintenance and 404; tests
5. Admin SPA and frontend tests
6. Manual browser check on gamma, docs and record

## 17. Not in Phase 05

- CMS pages, menus and the page builder (Phase 06). The header shows Home only until menus exist.
- Products and categories on the storefront (Phase 07).
- Customer sign-in pages.
- Full SEO (Phase 20).
- Plan-based limits on layouts or themes.
- Themes managed by platform staff without a deployment.
