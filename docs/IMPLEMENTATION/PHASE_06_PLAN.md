# Phase 06 — Implementation Plan: CMS & Visual Page Builder

**Status:** Approved by the user 2026-12-04 ("approved"). Implemented 2026-12-04; awaiting review ([PHASE_06_RECORD.md](PHASE_06_RECORD.md)).
**Brief:** [docs/claude-spec/phases/PHASE_06_CMS_PAGE_BUILDER.md](../claude-spec/phases/PHASE_06_CMS_PAGE_BUILDER.md)
**Decisions:** P6-D1 … P6-D4 and P6-D15 … P6-D17 (user, 2026-12-04) in [PHASE_06_PLANNING_LOG.md](PHASE_06_PLANNING_LOG.md); defaults P6-D5 … P6-D14 in §14, awaiting approval.

| ID | Decision |
|---|---|
| P6-D1 | The **home page is a builder page**, seeded from today's hero + product area |
| P6-D2 | **Contact form and newsletter work now**: saved, contact emailed to the store, admin inbox, subscriber CSV export |
| P6-D3 | A store **media library** on the store's own S3 |
| P6-D4 | **dnd-kit** + **TipTap** in the admin, **HTMLPurifier** on the server |
| P6-D15 | The **main menu follows the product category tree automatically, at any depth**, plus extra links the admin adds (CR-03) |
| P6-D16 | Desktop main menu is a **mega menu**; phones get a drawer you tap through level by level |
| P6-D17 | Phase 06 builds the **n-level menu engine and display now**; the category source plugs in during Phase 07 |

## 1. What you get

**Store admin**: new sidebar entries under **Online store**:

| Screen | What it does |
|---|---|
| **Pages** | List of pages with status (Draft, Published, Scheduled, Changes not published, Archived), search and filters. "Home page" is pinned at the top. Create, duplicate, archive, restore. |
| **Page editor (builder)** | Widget library on the left, the page canvas in the middle, the settings panel on the right; live preview at Phone / Tablet / Desktop; undo / redo; autosave of the draft; Publish / Schedule; Page settings (title, URL, SEO, featured image, template); History with Preview and Roll back. |
| **Menus** | **Main menu**: the product category tree, automatically and at any depth (from Phase 07), plus your own links (pages, URLs, "Our stores") at any level; drag to reorder top-level items. **Footer menu**: built by hand. |
| **Media** | The store's image library: upload (the store's own S3), alt text, search, "used in", delete when not in use. The Design screen's logo/favicon pickers use it too. |
| **Forms → Messages** | Contact-form messages: new / read / archived, view, delete. |
| **Forms → Subscribers** | Newsletter sign-ups with consent time; export CSV; unsubscribe / delete. |

**Public storefront**:
- `/` shows the **published home page** built in the builder. Until a store publishes one, the layout's current home page keeps showing, so nothing changes for existing stores.
- `/pages/<slug>` shows published pages. Old URLs redirect (301) after a slug change; archived pages answer 410 or redirect where the admin chose.
- The header shows the **main menu** as a mega menu on desktop and a level-by-level drawer on phones; the footer shows the footer menu.
- Contact and newsletter forms work without JavaScript.
- Drafts, scheduled versions not yet due, and archived pages are never served publicly.

## 2. Reuse

| From | Reused for |
|---|---|
| Phase 03 | `Permission` catalog + role editor, `AuditLogger`, `_permission` routes, `AuthenticatedApiController`, `RateLimiter` (form spam) |
| Phase 04 | `SettingsService` (store contact email, time zone), `AuthNotifier`'s mail path through the store's SMTP (P4-D5), integrations (`google_maps` for the map widget) |
| Phase 05 | draft → publish → append-only versions → rollback with `revision` locking (`DesignService` pattern); `StaffViewer` previews; `StorefrontController::renderPage` (CSP nonce, `noindex`, `no-store`); `StorefrontView` layout → shared template lookup; manifest field validation (`LayoutSettingsValidator`, generalised); `storefront_assets` + content-based image checks + the store's own S3 (Addendum A); admin `PreviewFrame` and device widths |

No duplicate models: images extend `storefront_assets`; product widgets read from a small interface that Phase 07 implements.

## 3. Page content: structured, validated JSON

A page's content is **sections → columns → widgets**:

```json
{
  "schema": 1,
  "sections": [
    {
      "id": "s_8f2k1c",
      "settings": { "width": "contained", "background": "surface", "padding": "m", "visible_on": ["phone", "tablet", "desktop"] },
      "columns": [
        { "id": "c_19ab3d", "width": { "phone": 12, "tablet": 6, "desktop": 6 },
          "widgets": [
            { "id": "w_77c0e1", "type": "heading", "settings": { "text": "About us", "level": "h2", "align": "start" } }
          ] }
      ]
    }
  ]
}
```

- **Every value is validated** against the widget's schema on every save and again before publishing. Unknown widget types or fields are refused (422 with the path, e.g. `sections.0.columns.1.widgets.2.settings.url`).
- **Limits**: 60 sections, 4 columns per section, 40 widgets per column, 400 widgets per page, 512 KB per page.
- **Section settings**: width (contained / full), background (none / surface / primary / secondary / accent / image from the media library), padding (none, S, M, L), visible on phone / tablet / desktop.
- **Column widths** per device (Bootstrap 12-column grid): presets 1, 2 (50/50, 33/67, 67/33), 3 and 4 columns; on phones columns stack by default.
- **Colors come from the theme**: widgets choose a theme color by name (primary, surface, accent, …), never a raw hex, so pages follow the store's theme and stay readable when the theme changes (P6-D12).

## 4. Widget registry (extensible like layouts and themes)

**Adding a widget is adding files**, no core change:
- `storefront/widgets/<type>/widget.json`: name, icon, category, description, settings schema with defaults, limits, `requires` (e.g. `products`)
- `storefront/shared/templates/element/widget/<type>.php`: the renderer
- a layout may override any widget's look in `storefront/layouts/<code>/templates/element/widget/<type>.php`

`WidgetRegistry` finds and validates every `widget.json` (broken ones are skipped and reported, as with layouts). The admin builder generates each widget's settings form from the schema. A test checks every widget: valid schema, defaults pass validation, renders with defaults in every layout × theme.

**Renderer contract**: a widget template receives only `settings` (validated and resolved: media ids become URLs + alt text, links become hrefs), `widget` (id, type) and the shared page context (store, theme). It may not query the database; data-backed widgets get their data from a provider resolved before rendering (`ProductFeed`, `ReviewFeed`, `LocationFeed`).

**Field types** (one fixed list; `LayoutSettingsValidator` grows into a shared `FieldValidator` used by layouts and widgets):

| Type | Rule |
|---|---|
| `text` | max length; escaped on output |
| `richtext` | TipTap HTML, cleaned by HTMLPurifier with a fixed allowlist (§9) |
| `select`, `boolean`, `integer` | as in Phase 05 |
| `link` | `{kind: page, page: <uuid>}`, `home`, `stores`, or `url` (`https://`, `mailto:`, `tel:`, site-relative `/…`); a link to an unpublished page renders as plain text |
| `media`, `media_list` | ids from the media library (images only); `media_list` has a max count |
| `theme_color` | one of the theme token names |
| `video` | a YouTube or Vimeo URL, stored as provider + video id; rendered with `youtube-nocookie.com` / `player.vimeo.com` |
| `datetime` | ISO date-time, store time zone |
| `email` | the form's recipient override |
| `items` | a repeatable group of the types above, with min / max (FAQ entries, testimonials, slides, logos) |
| `product_source` | `featured`, `new`, `best_selling`, `category` (+ count); resolved by Phase 07 |

**Initial widgets** (all from the brief):

| Category | Widgets | Works now? |
|---|---|---|
| Basic | heading, text (rich text), image, gallery, video, image + text, call to action (button), spacer, divider | Yes |
| Marketing | hero / banner (image or color background, heading, text, up to 2 buttons; slider with up to 5 slides), promo banner, countdown (to a date; hides or shows a message when over), testimonials (entered by the admin), logos, FAQ (accordion) | Yes |
| Store | social links (from the layout's social settings), map (Google Maps when the integration is enabled; otherwise the address and a directions link), contact form, newsletter | Yes |
| Products (Phase 07) | product grid, featured / new / best-selling products, product carousel, category grid, category carousel | Placeable and configurable now; **labelled sample products in previews; render nothing on the public storefront until Phase 07** provides the catalog (P6-D10) |
| Reviews | reviews | Placeable now; renders nothing publicly until a reviews source exists (Phase 07 or later) |

Carousels, the accordion and the countdown use the storefront's own script bundle (no inline scripts); without JavaScript they degrade to a static list / open content / the target date.

## 5. Pages, versions, schedule, archive, redirects

**Draft and versions** (same pattern as the store design):
- Every page has **one draft**: title, slug, template, SEO fields, featured image, content, with a `revision` number. Autosave every few seconds; a stale save → 409 "Someone else changed this page; reload".
- **Publish** copies the draft into an append-only **version** (`version_no` per page) with a note.
- **Schedule**: publish with a future "go live at" time. No cron is needed: the storefront always serves the newest version whose go-live time has passed (P6-D7). The list shows "Scheduled for 12 Dec, 09:00".
- **History**: every version with who / when / note; **Preview**, **Load into editor** (copies it into the draft, publishes nothing) and **Roll back** (publishes a copy as a new version).
- **Changes not published**: shown when the draft differs from the live version; **Discard changes** resets the draft to the live version.

**Archive and redirects**:
- **Archive** takes a page off the storefront. The admin chooses what visitors get: **410 Gone**, or a **301 redirect** to another page or URL. **Restore** brings it back as a draft.
- **Slug change** of a published page creates a 301 redirect from the old URL automatically (P6-D8).
- **Redirects list** (Pages → Redirects): automatic and manual redirects, from path → to path, 301 / 302; loops and chains are refused. Phase 20 builds on it.
- The **home page** can't be archived, deleted or given a slug.

**Page templates** (the brief's "template" field): a layout lists the page templates it offers in its manifest; shared defaults:
- `default`: header, page title, content, footer
- `full_width`: no page title, sections may go edge to edge
- `landing`: no navigation menu or footer links (for campaigns)

A layout that doesn't define a template falls back to the shared one.

**SEO fields**: SEO title, meta description, "hide from search engines" (`noindex`), featured image (used as the social share image, `og:image`). Canonical URL is the page's own `/pages/<slug>`. Sitemap, robots and structured data are Phase 20.

## 6. Home page (P6-D1)

- The home page is a page flagged `is_home`. It is created the first time an admin opens it, **seeded** from the current layout's hero settings (heading, text, button) followed by a "featured products" widget.
- Until the home page is **published**, `/` keeps showing the layout's built-in home page, so publishing is the switch.
- After that, the layout's "Home page hero" settings are no longer used; Design → Layout settings shows a note pointing to Pages → Home page.
- Rolling back to a version before the first publish isn't possible; "Unpublish home page" returns `/` to the layout's built-in home page.

## 7. Menus (P6-D9, P6-D15 … P6-D17, CR-03)

**Two menus**, in two locations shared by all layouts:

| | **Main menu** (header) | **Footer menu** |
|---|---|---|
| Built from | the **product category tree, automatically, at any depth** (P6-D15), plus extra items the admin adds | items the admin adds |
| Depth | **unlimited** (n levels) | two levels (heading + links) |
| Desktop | **mega menu** (P6-D16) | columns |
| Phone | a drawer you **tap through level by level** (Back / "All in Clothing") | stacked lists |

**Main menu items** are one tree of mixed items:
- **Category source** (one special item, "Product categories"): expands at render time into the category tree, so new categories and subcategories appear by themselves; order follows the catalog. A category can be hidden from the menu (a category setting in Phase 07). The admin places it in the tree (usually first) and may add items before or after it.
- **Own items**: page, home, "Our stores", URL; and from Phase 07 a single category or product. Any item can have children at any level.
- **Order**: the admin drags to reorder the items they control; categories follow the catalog's own order.

**Engine built now, categories plug in later (P6-D17)**:
- `menu_items` is an adjacency tree (`parent_id`, `position`) with **no depth limit**; loading is one query per menu, built into a tree in PHP (no recursive SQL).
- A `MenuSource` interface turns a "source" item into children at render time. Phase 06 ships the interface and the "Product categories" item type; until Phase 07 implements `CategoryMenuSource`, the item shows nothing on the storefront and "Available after products" in the editor. Previews show labelled sample categories three levels deep, so the mega menu and drawer can be checked now.
- **Guards**: at most 500 own items per menu; the rendered menu is capped at 8 levels and 1,000 links (deeper levels are reachable through the category pages themselves), so one huge catalog can't produce an unusable or very slow header. Cycles are refused on save.
- The rendered tree is cached per store and cleared when a menu, a page's publication or (Phase 07) a category changes.

**Mega menu** (shared element `sf_mega_menu`, used by both layouts; a layout may override it):
- Top level in the header bar. Opening a top item (hover with a short delay, click, or Enter/Space) shows a wide panel: level 2 as column headings, level 3 and deeper as indented lists under them, plus "View all <category>" links. Optional promo image per top item comes with Phase 07 categories (not now).
- Keyboard and screen readers: buttons with `aria-expanded`, arrow keys move between items, Escape closes, focus returns to the top item. Without JavaScript the top items are plain links.
- **Phone drawer**: the Phase 05 offcanvas menu becomes a level-by-level drill-down (tap a category → its children slide in, with Back and "All in <category>").
- Layout settings: Classic and Minimal both get the mega menu; the existing navigation style options (bar / underline / pills, alignment) still apply to the top level.

**Saving**: no draft for menus; saving changes the live menu, with an audit entry (as most store systems do). Items linking to an unpublished or archived page are hidden from the storefront and flagged in the editor.

**Fallback**: a location with no menu shows today's automatic navigation (Home, plus "Our stores" when it has locations), so existing stores don't lose their header links.

## 8. Media library (P6-D3)

- **`storefront_assets` grows into the media library** (no second table): new kind `image` next to `logo` / `favicon`; new columns `alt_text`, `title`. Same content-based type checks, size limits from the store's Media storage settings, never SVG, the store's own S3, 409 `MEDIA_STORAGE_NOT_CONFIGURED` until storage is set up.
- Path: `<folder>/storefront/media/<random>.<ext>`.
- **Usage tracking**: a `media_usages` table records which page drafts, page versions and design versions use each image, updated on every save and publish. The library shows "Used in: Home page, About us".
- **Delete rule** (P6-D11): refused while a draft, a live or scheduled version, or the store design uses the image. Images used only by old versions can be deleted after a warning; rolling back to such a version shows the page without that image.
- **Not in this phase**: automatic resized variants (thumbnails, WebP). Pages use `width`/`height`, `loading="lazy"` and `srcset` only where a CDN that resizes is configured later. Recorded as a limitation.

## 9. Rich text and security

- **Rich text**: TipTap in the admin with a fixed toolbar: paragraph, headings H2–H4, bold, italic, underline, link, bulleted and numbered lists, quote. The server cleans every `richtext` value with **HTMLPurifier** using the same allowlist: those tags only, no `style`, `class`, `id` or event attributes; links `https`/`mailto`/`tel`/site-relative only, external links get `rel="noopener noreferrer"`. The cleaned HTML is what's stored and rendered.
- **No code anywhere**: no HTML, CSS or JavaScript widget, no embed codes. Videos and maps are built from validated ids, not pasted iframes (P6-D12).
- **Escaping**: every other value is escaped in templates. URLs pass the `link` rule.
- **CSP**: unchanged except `frame-src` gains `https://www.youtube-nocookie.com https://player.vimeo.com` on pages with a video, and Google Maps on pages with a map; `img-src` as in Addendum A.
- **Drafts never public**: the public routes read only versions with a passed go-live time; previews need a staff session with `pages.view` (the Phase 05 rules: a leaked preview link shows the live page).
- **Tenant isolation**: everything lives in the store's database; other stores' page, media and menu ids are simply not found.

## 10. Contact form and newsletter (P6-D2)

| | Contact form | Newsletter |
|---|---|---|
| Fields | name, email, phone (optional, per widget setting), message | email, optional name, consent checkbox with the store's consent text |
| Stored in | `contact_messages` | `newsletter_subscribers` (email unique; re-subscribing updates consent) |
| Then | email to the store's contact email (or the widget's recipient) through the store's SMTP, else the platform transport; `Reply-To` = the visitor | nothing sent now (no double opt-in email; campaigns and confirmation emails are Phase 20) (P6-D13) |
| Admin | Forms → Messages: list, view, mark read, archive, delete | Forms → Subscribers: list, search, export CSV, unsubscribe, delete |

**Spam and abuse**:
- a hidden honeypot field and a signed "form shown at" time (too-fast submissions are dropped silently)
- rate limits through `RateLimiter`: 5 per 10 minutes per visitor IP and form type, 200 per hour per store
- CSRF token (Cake's form protection on the storefront form)
- input limits (message 5,000 characters), header-injection-safe email fields
- visitor IPs are stored only as a keyed hash
- the POST answers with a redirect back to the page and a "Thanks, we'll be in touch" / "You're subscribed" message (works without JavaScript)

## 11. Database (tenant migrations, `config/Migrations/Tenant`)

| Table | Columns (main) |
|---|---|
| `pages` | `id`, `uuid`, `is_home` (unique when true), `status` (`active` / `archived`), `archive_action` (`gone` / `redirect`), `archive_redirect`, draft fields: `title`, `slug` (UNIQUE), `template`, `seo_title`, `seo_description`, `noindex`, `featured_media_id`, `content` JSON; `revision`, `created_by`, `updated_by`, `created`, `modified` |
| `page_versions` | `id`, `page_id` (FK, cascade only with the page), `version_no` (UNIQUE per page), the same content fields as a snapshot, `go_live_at`, `source` (`publish` / `rollback` / `unpublish`), `rolled_back_from`, `note`, `published_by`, `published_at`. Never updated. |
| `menus` | `id`, `uuid`, `name`, `location` (UNIQUE nullable: `header` / `footer`), `created`, `modified` |
| `menu_items` | `id`, `menu_id` (FK cascade), `parent_id` (self FK cascade; **no depth limit**), `position`, `label`, `link_kind` (`page` / `home` / `stores` / `url` / `source`; `category` / `product` added in Phase 07), `source` (`categories`), `page_id` (nullable), `url`, `new_tab`; index `menu_id, parent_id, position` |
| `redirects` | `id`, `from_path` (UNIQUE), `to_path`, `status_code` (301 / 302), `source` (`auto` / `manual`), `page_id`, `created_by`, `created`, `modified` |
| `media_usages` | `media_id`, `owner_type` (`page_draft` / `page_version` / `design_draft` / `design_publication`), `owner_id`; PK on all three |
| `contact_messages` | `id`, `uuid`, `page_id`, `name`, `email`, `phone`, `message`, `status` (`new` / `read` / `archived`), `ip_hash`, `created`, `modified` |
| `newsletter_subscribers` | `id`, `uuid`, `email` (UNIQUE), `name`, `status` (`subscribed` / `unsubscribed`), `consent_text`, `consented_at`, `source_page_id`, `ip_hash`, `unsubscribed_at`, `created`, `modified` |
| `storefront_assets` (changed) | kind `image` allowed; add `alt_text`, `title` |

Indexes for the public lookups (`slug`, `from_path`, `page_id + go_live_at`) and admin lists (`status`, `created`). Migrate → rollback → migrate is tested. Stores cloned from a template inherit its pages, menus and media (intended, as with the design).

## 12. APIs and permissions

**Permissions** (grantable by the Super Admin; Super Admin always has them; P6-D14):

| Permission | Allows |
|---|---|
| `pages.view` | see pages, versions, menus, redirects; preview drafts and versions |
| `pages.manage` | create / edit / duplicate / archive / restore pages; edit menus and redirects |
| `pages.publish` | publish, schedule, unpublish home, roll back |
| `media.view` / `media.manage` | browse / upload, edit alt text, delete media |
| `forms.view` / `forms.manage` | read messages and subscribers / change status, delete, export CSV (audited) |

**Admin API** (store host, `/api/v1/admin`, staff session + CSRF, `_permission` on every route):

| Method | Path | Permission | Notes |
|---|---|---|---|
| GET | `/pages` | pages.view | filters: status, search; paginated |
| POST | `/pages` | pages.manage | `{title, slug?, template?}` → 201 |
| GET | `/pages/home` | pages.view | creates and seeds the home page on first use |
| GET / PUT | `/pages/{uuid}` | view / manage | PUT `{revision, title?, slug?, template?, seo…, featured_media_id?, content?}` → 200 · 409 · 422 |
| DELETE | `/pages/{uuid}/draft` | pages.manage | discard changes |
| POST | `/pages/{uuid}/duplicate` | pages.manage | |
| POST | `/pages/{uuid}/publish` | pages.publish | `{revision, go_live_at?, note?}` → 201 |
| POST | `/pages/{uuid}/archive`, `/restore` | pages.manage | archive `{action: gone \| redirect, to?}` |
| POST | `/pages/home/unpublish` | pages.publish | |
| GET | `/pages/{uuid}/versions` | pages.view | |
| POST | `/pages/{uuid}/versions/{n}/load`, `/rollback` | manage / publish | |
| GET | `/widgets` | pages.view | widget registry: schemas, defaults, categories, `available` flags |
| GET / POST / PATCH / DELETE | `/menus`, `/menus/{uuid}` | view / manage | PUT the whole item tree in one request (validated, transactional) |
| GET / POST / PATCH / DELETE | `/redirects`, `/redirects/{id}` | view / manage | |
| GET / POST / PATCH / DELETE | `/media`, `/media/{id}` | media.view / media.manage | multipart upload; PATCH alt text / title; DELETE → 409 when in use |
| GET / PATCH / DELETE | `/forms/messages`, `/forms/messages/{uuid}` | forms.view / forms.manage | |
| GET / PATCH / DELETE | `/forms/subscribers`, `/forms/subscribers/{uuid}` | forms.view / forms.manage | |
| GET | `/forms/subscribers/export` | forms.manage | CSV, audited |

The Phase 05 `/design/assets` endpoints keep working (logo / favicon) on the same table.

**Storefront routes**: `/` (home), `/pages/{slug}`, `POST /forms/contact`, `POST /forms/newsletter`, `GET /__pages/preview/{uuid}?version=<n>` (staff, `pages.view`; draft when no version). The catch-all 404 first checks `redirects`.

All changes are audited (`page.created`, `page.published`, `menu.updated`, `media.deleted`, `subscribers.exported`, …) and appear in Settings → History.

## 13. Admin SPA

| Screen | Details |
|---|---|
| `PagesPage` | table: title, URL, status badge, last edited, live version; filters; "New page" dialog (title → slug suggestion, template) |
| `PageEditor` (builder) | **left**: widget library by category with search; **middle**: canvas of sections → columns → widgets, drag to add from the library and to reorder (dnd-kit, keyboard accessible); each widget shows a readable mini-render; toolbar per item: move up/down, duplicate, delete, hide on device; **right**: settings panel generated from the schema (TipTap for rich text, media picker, link picker, repeater for items); **top bar**: device switch, undo / redo (50 steps), autosave state, Preview, Publish / Schedule, Page settings, History |
| Live preview | the real storefront rendering of the saved draft in the Phase 05 `PreviewFrame` at Phone / Tablet / Desktop, refreshed after each autosave; the canvas itself is a structural editor, not a pixel copy (P6-D6) |
| `MenusPage` | Main menu / Footer menu tabs; a nested tree editor with no depth limit (drag to reorder and to nest, keyboard "indent / outdent"), collapse/expand, the "Product categories" source item, item dialog with link picker |
| `RedirectsPage` | list, add, edit, delete |
| `MediaPage` / `MediaPicker` | grid with upload (drag files), alt text, "used in", delete; picker dialog reused in the builder and the Design screen |
| `MessagesPage`, `SubscribersPage` | lists with status filters, detail drawer, export |

- The builder is **loaded only on its own route** (code-split), so TipTap and dnd-kit don't slow down the rest of the admin.
- Read-only without `pages.manage`; Publish only with `pages.publish`.
- Loading, error and empty states, accessible labels, focused error summary, keyboard reorder, as in Phases 03–05.
- Validation errors from the server point to the widget: the canvas highlights it and opens its settings.
- Dashboard checklist: "Publish your home page", "Set up your menu".

## 14. Defaults I'll use unless you object

| ID | Default |
|---|---|
| P6-D5 | Pages live at **`/pages/<slug>`** (keeps `/products`, `/cart`, … free for later phases); the home page at `/` |
| P6-D6 | The builder canvas is a **structural editor with mini-renders**, next to a **live server-rendered preview**, rather than a full pixel-perfect canvas. This keeps one renderer (the storefront's), so the preview is always what visitors get. |
| P6-D7 | **Scheduling needs no cron**: the storefront picks the newest version whose go-live time has passed. Scheduled unpublish is not included. |
| P6-D8 | Slug change on a published page → automatic 301; archived pages → 410 or a chosen redirect; a manual redirects list |
| P6-D9 | Menus: main (header) + footer locations, **saved live** (no draft), audited; fallback to today's automatic navigation. Main menu depth is unlimited (P6-D15); footer two levels |
| P6-D10 | Product, category and reviews widgets can be placed now; samples in previews, **nothing on the public storefront until Phase 07** |
| P6-D11 | Media can't be deleted while a draft, live/scheduled version or the design uses it; images used only in old versions can be deleted after a warning |
| P6-D12 | Widget colors are **theme color names**, never raw hex; no HTML / CSS / JS / embed-code widgets |
| P6-D13 | Newsletter: **single opt-in** with a consent checkbox, consent text and time stored; confirmation emails and campaigns in Phase 20 |
| P6-D14 | New permissions `pages.*`, `media.*`, `forms.*`, granted automatically only to Super Admin |

## 15. Tests (acceptance mapping)

| Brief criterion | Tests |
|---|---|
| Create, preview, save and publish a page | API flow: create → save draft → staff preview shows the draft → publish → `/pages/<slug>` shows it; frontend: builder add / reorder / duplicate / delete, autosave, publish dialog |
| Public shows only published versions | drafts, unpublished pages, future scheduled versions and archived pages are never served; preview parameters without a staff session or without `pages.view` show the live page; draft edits after publishing don't reach the storefront |
| Widget configuration validates | every widget schema valid and its defaults valid; each field type's bad values refused (script in text escaped, `javascript:` links, raw hex, unknown widget/field, over-limit items); HTMLPurifier strips `<script>`, `on*` attributes, `style`, iframes |
| Revisions and rollback | publish v1, v2 → rollback to v1 creates v3 with v1's content; load-into-editor leaves the live page unchanged; 409 on stale revision; scheduled version goes live exactly when its time passes (clock injected) |
| Persists and tenant-isolated | two test stores: B's pages, menus, media, messages, subscribers invisible to A; A's session on B → 401; same slug in both stores is fine |
| Redirects | slug change → 301 from the old URL; archive → 410 / redirect; loop and chain refused |
| Menus | tree save validation (cycles, links, size caps), any depth saved and rendered (e.g. 6 levels), hidden items for unpublished pages, fallback navigation; the category source renders nothing until Phase 07 and sample categories in previews; mega menu and drawer markup (`aria-expanded`, links work without JS); render caps (8 levels, 1,000 links) |
| Forms | contact saved + mail sent (store SMTP and platform transport), honeypot, too-fast, rate limit, CSRF, header injection; newsletter unique email, re-subscribe, export CSV audited |
| Media | upload / alt text / in-use delete refused / old-version-only delete allowed, usage tracking updated on save and publish |
| Home page | before publish `/` = layout home; after publish = builder home; unpublish returns to the layout home; seeded from hero settings |
| Permissions | every route with and without its permission |
| Rendering | every widget × every layout × every theme renders; CSP `frame-src` for video / map pages |

Plus migrate → rollback → migrate, and all existing tests.

## 16. Documentation

- New `docs/CMS.md`: content model, widget registry and **how to add a widget**, field types, versions / schedule / archive / redirects, menus, media, forms, security.
- Updated: STOREFRONT (routes, home switch, forms), STOREFRONT_DESIGN (page templates, widget overrides per layout, home hero note), SECURITY (rich-text cleaning, forms, CSP), API_STANDARDS, DATABASE_DESIGN, DATABASE_RELATIONSHIPS, AUTH_ARCHITECTURE (permissions), TESTING_STRATEGY, DEPENDENCIES, README.
- Phase 06 log, record and tracker.

## 17. New dependencies (P6-D4)

| Package | Where | Why |
|---|---|---|
| `ezyang/htmlpurifier` | composer | rich-text cleaning (LGPL-2.1) |
| `@dnd-kit/core`, `@dnd-kit/sortable`, `@dnd-kit/utilities` | npm | accessible drag-and-drop (MIT) |
| `@tiptap/react`, `@tiptap/pm`, `@tiptap/starter-kit` (+ link / underline extensions if not in the kit) | npm | rich-text editor (MIT) |

Exact versions are checked at install time and recorded in DEPENDENCIES.md.

## 18. Risks and assumptions

- **Size**: this is the largest phase so far. I'll build it in the order of §19 and keep every step tested; if something has to be cut to keep quality, I'll ask before cutting rather than leave it half-done.
- **Product widgets** depend on Phase 07; they're real, configurable widgets whose data provider returns nothing until the catalog exists. Not a fake implementation; documented.
- **Images are served as uploaded** (no resizing yet). Large uploads make slow pages; the size limit in Media storage is the control for now.
- **Emails from the contact form** use the store's SMTP when tested, otherwise the platform transport; locally that's the file transport, so real delivery is checked when SMTP is configured.
- **HTMLPurifier cache** goes to `tmp/` (writable on deployment; noted in DEPLOYMENT.md).
- **Search engines**: pages are server-rendered (P5-D1); sitemap and structured data wait for Phase 20.

## 19. Implementation order (after approval)

1. Dependencies, permissions, migrations, tables
2. `FieldValidator` (generalised from Phase 05), HTMLPurifier wrapper, `WidgetRegistry` + all widget schemas; unit tests
3. `PageService` (draft, publish, schedule, versions, rollback, archive, home), `RedirectService`, `MenuService`, media library + usage tracking; APIs and HTTP tests
4. Storefront: page rendering, widget templates, page templates, menus in both layouts, redirects, forms (`FormSubmissionService`), CSP; tests
5. Admin SPA: Pages, builder, Menus, Redirects, Media, Messages, Subscribers; frontend tests
6. Manual browser check on gamma (build a home page and an About page, menu, contact form), docs, record

## 20. Not in Phase 06

- Products, categories and reviews data (Phase 07+); their widgets render publicly once those exist, and the main menu's category source (`CategoryMenuSource`) is implemented in Phase 07.
- Sitemap, robots rules, structured data, SEO tooling (Phase 20).
- Newsletter campaigns and confirmation emails (Phase 20).
- Blog / articles (not in the brief).
- Multiple languages per page.
- Image resizing / variants.
- Password-protected or customer-only pages (later, with customer accounts in Phase 10).
- Custom HTML / CSS / JavaScript of any kind.
