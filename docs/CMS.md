# CMS: pages, page builder, menus, media and forms

Status: **Implemented in Phase 06** (2026-12-04).
- Plan: [IMPLEMENTATION/PHASE_06_PLAN.md](IMPLEMENTATION/PHASE_06_PLAN.md)
- Decisions P6-D1 … P6-D17: [IMPLEMENTATION/PHASE_06_PLANNING_LOG.md](IMPLEMENTATION/PHASE_06_PLANNING_LOG.md)
- How pages are served: [STOREFRONT.md](STOREFRONT.md). Layouts and themes: [STOREFRONT_DESIGN.md](STOREFRONT_DESIGN.md).

## 1. Content model

A page's content is **validated JSON**: sections → columns → widgets (`App\Cms\PageContent`).

```json
{ "schema": 1, "sections": [
  { "id": "s_8f2k1c", "settings": { "width": "contained", "background": "surface", "padding": "m" }, "hidden_on": [],
    "columns": [
      { "id": "c_19ab3d", "width": { "phone": 12, "tablet": 6, "desktop": 6 },
        "widgets": [ { "id": "w_77c0e1", "type": "heading", "settings": { "text": "About us" }, "hidden_on": ["phone"] } ] } ] } ] }
```

| Part | Rules |
|---|---|
| Section settings | `width` (contained / full = edge to edge), `background` (a theme color name or none), `background_image` (media id), `overlay` (none / light / dark), `padding` (none / s / m / l), `align` (columns top / middle / bottom) |
| Column width | 1–12 per device (Bootstrap grid); presets in the builder: 1, 2 (50/50, 67/33, 33/67), 3, 4 columns |
| `hidden_on` | `phone`, `tablet`, `desktop` (Bootstrap display classes on the storefront) |
| Ids | `[A-Za-z0-9_-]{1,32}`, unique within the page |
| Limits | 60 sections, 4 columns per section, 40 widgets per column, 400 widgets per page, 512 KB |

- Every save and every publish validates the whole content. Errors come back keyed by path, for example `content.sections.0.columns.1.widgets.2.settings.link`; the builder highlights that widget.
- Rendering resolves stored content against the **current** widget schemas: unknown widgets are skipped, invalid stored values fall back to defaults, so a newer widget never breaks an old version.

## 2. Widgets

**A widget is one folder**: `storefront/widgets/<type>/widget.json` + `template.php`. Adding a widget is adding a folder; nothing else changes (`App\Cms\Widgets\WidgetRegistry`). A broken widget is skipped and reported, like a broken layout.

`widget.json`:
```json
{
  "type": "faq", "name": "FAQ", "category": "marketing", "icon": "question-circle",
  "description": "Questions and answers that open when clicked.",
  "requires": null,
  "fields": {
    "heading": { "type": "text", "label": "Heading", "max": 100, "default": "Frequently asked questions" },
    "items": { "type": "items", "label": "Questions", "item_label": "Question", "min": 1, "max": 40,
               "fields": { "question": { "type": "text", "label": "Question", "max": 200, "default": "" },
                           "answer": { "type": "richtext", "label": "Answer", "max": 3000, "default": "" } },
               "default": [] }
  }
}
```

- `category`: basic, marketing, store, products.
- `requires`: `null`, `products` or `reviews`. Widgets whose data doesn't exist yet can be placed and configured; previews show labelled samples; the public storefront shows nothing (P6-D10). A section whose widgets are all waiting for data is left out completely, so there is no empty band.
- Every field needs a `default` that passes its own validation; `WidgetRegistryTest` checks every shipped widget.

**Field types** (`App\Cms\Fields\FieldValidator`, a fixed list):

| Type | Rule |
|---|---|
| `text` | `max`, optional `multiline`, `required`; escaped on output |
| `richtext` | `max` visible characters; cleaned by HTMLPurifier (§6) |
| `select`, `boolean`, `integer` | `options` / – / `min` + `max` |
| `link` | `{kind: none \| home \| stores \| page \| url}`; page = a page uuid; url = `https://`, site-relative `/…`, `mailto:` or `tel:`. A link to a page that isn't live renders as plain text. |
| `media`, `media_list` | ids from the media library; `media_list` has `max` |
| `theme_color` | a theme color **name** (P6-D12), optionally limited with `allow`; never a hex value |
| `video` | a YouTube or Vimeo link; only provider + id are used |
| `datetime` | `YYYY-MM-DDTHH:MM` in the store's time zone |
| `email` | one address (form recipient) |
| `items` | a repeatable group of the other types, with `min` / `max`; not nested |
| `product_source` | `{source: featured \| new \| best_selling \| category, count, category}` (Phase 07 resolves it) |

**Renderer contract**: `template.php` receives `$widget` (id, type), `$s` (settings, already resolved: links → `['href', 'external']` or null, media → `['url', 'alt', 'width', 'height']` or null, videos → `['embed', 'provider']`, dates → `['epoch_ms', 'over', 'label']`), `$data` (data-backed widgets), `$sample`, and the page variables (`$store`, `$settings`, `$cmsPage`, `$formToken`, `$formState`, `$sent`). Templates never query the database. Rich text is printed as is (cleaned when saved); everything else goes through `h()`.

**Layout overrides**: a layout may restyle any widget with `storefront/layouts/<code>/templates/element/widget/<type>.php` (same variables).

**The 26 widgets**: heading, text, image, gallery, video, image with text, button, spacer, divider; hero / slider, promo banner, countdown, testimonials, logos, FAQ, call to action; social links, map, contact form, newsletter sign-up; product grid, featured / new / best-selling, product carousel, category grid, category carousel, product reviews.

## 3. Pages, versions, scheduling, archive

| Concept | How it works (`App\Cms\PageService`) |
|---|---|
| Draft | One per page (the `pages` row). The builder autosaves it (1.5 s after a change) with `revision` locking: a stale save → 409. The public storefront never reads it. |
| Publish | Copies the draft into `page_versions` (append-only) with a note; now or at a time ("Schedule"). |
| Live version | Per page: the version with the **latest passed go-live time** (ties: highest number), skipping cancelled ones. No cron is needed (P6-D7). |
| Cancel schedule | A scheduled version that hasn't gone live can be cancelled (`cancelled_at`; the only update ever made to a version). |
| History | Every version: Preview, Load into editor (copies into the draft, publishes nothing), Roll back (publishes a copy now). |
| Discard changes | The draft becomes the live version again. |
| Unpublish | Adds a marker version (no content): the page is no longer served. For the home page, `/` shows the layout's built-in home page again. |
| Archive / restore | Archived pages answer **410 Gone** or a **301 redirect** to a chosen address; restoring makes the page an unpublished draft. The home page can't be archived. |
| Address change | Publishing a page whose address changed adds a 301 from the old address; older redirects to the old address move to the new one (no chains). |
| Templates | `default` (title above the content), `full_width` (no title), `landing` (no menus or footer links). Shared by all layouts (`storefront/shared/templates/Storefront/page.php`; a layout may override). |
| SEO fields | SEO title, description, "hide from search engines", featured image (`og:image`). Canonical = the page's own address. Sitemaps etc.: Phase 20. |

**Home page (P6-D1)**: created the first time an admin with `pages.manage` opens it, seeded from the live layout's hero settings plus a "featured products" row. `/` switches to it once it is published. After that, the layout's "Home page hero" settings are no longer used.

## 4. Menus (CR-03)

| | Main menu (`header`) | Footer menu |
|---|---|---|
| Depth | **any** | two levels |
| Content | your own links (pages, home, "Our stores", URLs) **plus** the "Product categories" item | your own links |
| Desktop | mega menu: level 2 as column headings, level 3+ as indented lists | columns |
| Phone | drawer you tap through level by level (Back, "All in …") | stacked lists |

- **"Product categories"** expands at render time into the category tree through the `App\Cms\Menu\MenuSource` interface. **Phase 07 implements `CategoryMenuSource`** and registers it in `MenuService` (`$sources['categories']`). Until then it shows nothing publicly; staff previews show `SampleCategories` (three levels).
- Saving replaces the whole tree in one transaction; no draft (P6-D9); audited (`menu.updated`, `menu.reset`).
- Rendering hides links to pages that aren't live, caps the result at **8 levels and 1,000 links**, and is cached per store (`storefront_menus` cache, cleared on menu saves and page publish / unpublish / archive / restore). Phase 07 must call `App\Cms\Menu\MenuCache::clear()` when categories change.
- A location with no saved menu shows the automatic navigation (Home, plus "Our stores" when it has locations).

## 5. Media library (P6-D3, P6-D11)

- `storefront_assets` holds logo, favicon **and** library images (kind `image`, path `storefront/media/…`), all in the store's own S3 (Phase 05 Addendum A). Uploads need media storage (409 `MEDIA_STORAGE_NOT_CONFIGURED` otherwise).
- Same checks as logos: real type from the content (jpg, png, webp, gif; never SVG), size from the store's media settings, at most 4000 × 4000 px.
- Alt text and an admin-only title. The storefront uses the alt text unless the widget overrides it.
- `media_usages` records which page drafts and versions use each image. **Delete rule**: blocked while a page draft, a live or scheduled version, or the store design uses it; if only earlier versions use it, the admin confirms (`?confirm=old_versions`) and rolling back to those versions shows them without the image.

## 6. Rich text and security

- Admin editor: TipTap (bold, italic, underline, strike, H2–H4, lists, quote, link).
- Server: `App\Cms\RichText` (HTMLPurifier) with the same allowlist: `p, br, h2–h4, strong, b, em, i, u, s, a[href|target], ul, ol, li, blockquote, hr`. No style / class / id / event attributes; schemes `https`, `mailto`, `tel` + relative; `target=_blank` gets `rel="noopener noreferrer"`. The cleaned HTML is what is stored.
- No HTML, CSS, JavaScript or embed-code widgets. Videos and maps are built from validated ids.
- Storefront CSP: `frame-src` opens only for pages with a video (`https://www.youtube-nocookie.com`, `https://player.vimeo.com`) or a map (`https://www.google.com`). Background images are `<img>` elements (no inline styles).

## 7. Forms (P6-D2, P6-D13)

| | Contact form | Newsletter |
|---|---|---|
| Stored in | `contact_messages` | `newsletter_subscribers` (email unique) |
| Then | emailed to the widget's recipient or the store's contact email, through the store's SMTP when active, else the platform transport (`App\Mailer\StoreTransport`); `Reply-To` = the visitor | single opt-in with the consent text and time stored; no email now (Phase 20) |
| Admin | Forms → Messages: new / read / archived, delete | Forms → Subscribers: unsubscribe, delete, CSV export (audited) |

**Protection** (`App\Cms\Forms\FormGuard`, `FormSubmissionService`):
- Only a form widget on a **live** page counts; its published settings are used, never values from the request.
- CSRF: an HttpOnly SameSite=Lax cookie `sf_form` + hidden HMAC token. Cake's CSRF middleware skips exactly these two POST paths.
- Too fast (< 3 s) or honeypot filled → looks like success, nothing saved. Token older than a day → "form expired".
- Rate limits: 5 per 10 minutes per visitor IP and form, 200 per hour per store (`Auth.limits.form_ip`, `form_store`).
- Visitor IPs are stored only as a keyed hash. The CSV export neutralises spreadsheet formulas.
- Without JavaScript: success → 303 back to the page (`?sent=<widget>`); problems → the page again (422) with the input and the messages.

## 8. Permissions

| Permission | Allows |
|---|---|
| `pages.view` | pages, versions, menus, redirects, widgets; staff previews |
| `pages.manage` | create / edit / duplicate / archive / restore pages; menus; redirects; create the home page |
| `pages.publish` | publish, schedule, cancel schedule, unpublish, roll back |
| `media.view` / `media.manage` | browse / upload, alt text, delete |
| `forms.view` / `forms.manage` | read / change status, delete, export subscribers |

Super Admin has them all; other roles get them in the role editor.

## 9. Adding things later

- **A widget**: add `storefront/widgets/<type>/` (manifest + template). Run `vendor/bin/phpunit tests/TestCase/Cms/WidgetRegistryTest.php` and `tests/TestCase/Controller/Storefront/CmsPagesTest.php` (renders every widget in every layout × theme).
- **A field type**: add it to `FieldValidator::TYPES`, `check()`, `references()` (if it points at media or pages), `PageRenderer::transform()` and the admin `FieldInput`.
- **Product data (Phase 07)**: implement `App\Cms\Render\CatalogFeed` and `App\Cms\Menu\MenuSource` for categories; construct `WidgetRegistry` with `['products']` available.
