# Storefront (public store pages)

Status: **Phase 05**: the foundation, home page, 404 and maintenance pages. CMS pages come in Phase 06, products in Phase 07, full SEO in Phase 20.

Design (layouts and themes): [STOREFRONT_DESIGN.md](STOREFRONT_DESIGN.md).

## 1. Rendering (decision P5-D1)

- **Server-rendered CakePHP pages** with Bootstrap 5.3, so search engines get real HTML (master §9).
  - No Node server in production.
  - Small React parts can be added later where interaction needs them (cart, search).
- `App\View\StorefrontView` reads templates **only** from the active layout's folder (`storefront/layouts/<code>/templates/`) and then `storefront/shared/templates/`.
- **CSS**: one file per layout, built by Vite from `styles/layout.scss`, at `/build/assets/layout-<code>-*.css`. The Vite manifest key is `../storefront/layouts/<code>/styles/layout.scss`.
- **JS**: one shared storefront script (`frontend/src/storefront/main.ts`: Bootstrap collapse and offcanvas for the mobile menu).

## 2. Routes (store hosts only)

| Path | Controller | Notes |
|---|---|---|
| `/` | `Storefront\HomeController::index` | Live design. `?preview=draft` / `?preview_version=n` for admins with `design.view`. |
| `/__design/preview` | `Storefront\DesignPreviewController::view` | Staff-only try-on preview ([STOREFRONT_DESIGN.md §7](STOREFRONT_DESIGN.md)) |
| `/stores` | `Storefront\LocationsController::index` | "Our stores" (Addendum A): active locations marked for the locator, with opening hours ("Open now" in the store time zone), pick-up note and a directions link; an embedded Google map when the store's Google Maps integration is enabled with "show a map". 404 when no location is in the locator. The navigation gains "Our stores" automatically. |
| `/admin`, `/admin/*` | `SpaController` | Store admin (unchanged) |
| any other path | `Storefront\HomeController::notFound` | The layout's 404 page (unknown `/api/...` paths still get the JSON 404) |

- The platform host has no storefront: it gets the "no store at this address" page.
- The CakePHP welcome page (`PagesController`, `/pages/*`) was removed in Phase 05.

## 3. Store states

| State | What visitors get |
|---|---|
| Platform state (Phase 02: suspended, provisioning, terminated, …) | The platform state pages. These always win. |
| Storefront status **maintenance** (Phase 04 setting) | The layout's maintenance page: **503** with `Retry-After: 3600`, `noindex`, `no-store`. |
| Maintenance, viewed by a signed-in store admin | The store, with a "Maintenance mode" bar. A customer session doesn't count. |
| No published design yet | The default design: Classic + Daylight with default settings. |

## 4. Response headers

| Header | Value |
|---|---|
| `Content-Security-Policy` | `default-src 'self'`; `script-src 'self'` (no inline scripts); `style-src 'self' 'nonce-…'` (only the theme token block); `img-src 'self' data:` + the store's own CDN or S3 bucket hosts (Addendum A); `frame-src 'none'` (on `/stores` with Maps: `https://www.google.com`); `object-src 'none'`; `base-uri 'self'`; `form-action 'self'`; `frame-ancestors 'none'` (previews: `'self'`) |
| `X-Frame-Options` | `DENY` (previews: `SAMEORIGIN`) |
| `X-Content-Type-Options` | `nosniff` |
| `Referrer-Policy` | `strict-origin-when-cross-origin` |
| `Cache-Control` | `no-cache` (previews and maintenance: `no-store`) |
| `X-Robots-Tag` | `noindex, nofollow` on previews, maintenance and 404 pages |

**Page head:**
- `<html lang>` comes from the store locale.
- `<title>` is the store name.
- A canonical URL on the store's primary host.
- A favicon if one was uploaded.

**Debug mode:** with `VITE_DEV_SERVER_URL` set, the dev server origin is added to `script-src` and `style-src`.

## 5. What a page receives (`App\Storefront\StorefrontRenderer`)

| Variable | Contents |
|---|---|
| `store` | name (business name, or the display name), contacts, currency, locale, `lang`, maintenance message |
| `footerLocations` | active locations marked "show in footer" (default: the primary one). Layouts show them when their footer setting "Show your footer locations" is on. |
| `locatorLocations` | active locations marked "show on Our stores" |
| `timezone` | the store time zone (opening hours) |
| `settings` | the layout settings |
| `themeCss` | the token CSS variables |
| `logoUrl`, `faviconUrl` | image URLs (CDN, or a short signed URL) |
| `navigation` | `[Home]`, plus "Our stores" when the locator has locations; Phase 06 menus replace it |
| `socialNetworks` | network names for the social links |
| `sample` | true only in previews |
| `adminBar` | preview / maintenance notice, only for admins |

## 6. Known limitations

- **CSS size**: each layout's CSS includes all of Bootstrap (about 32 KB gzipped). Trimming unused components is possible later.
- **Image URL lifetime**: without a CDN, image URLs are signed for 15 minutes. That is fine for pages rendered per request; set a CDN URL in the store's Media storage settings before adding full-page caching.
- **Menu**: navigation shows Home only until Phase 06 menus.
- **Products**: the product area is empty on the public storefront until Phase 07.
