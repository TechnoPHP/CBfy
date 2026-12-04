# Phase 05 — Planning Log

Running record of Phase 05 (theme management) planning. No code until the plan is approved.

## 2026-12-04 — Start
- User: "start Phase 05". Phase 04 is complete and approved, and the commits up to `9d5684d` are pushed.
- Read `docs/claude-spec/phases/PHASE_05_THEMES.md` in full. Scope:
  - a catalog of platform-managed themes
  - per store: select, preview, activate and configure a theme
  - theme settings: colors, typography, header/footer, navigation, layout and responsive options
  - separate draft and published configurations; version history and rollback
  - theme asset references and validation
  - permission checks for preview, publish and rollback
- Security: theme code is platform-managed. Stores configure only supported settings; no uploaded PHP or arbitrary JavaScript.
- Acceptance:
  - store A can't see or activate store B's theme configuration
  - drafts don't affect the public storefront until published
  - the published theme can be previewed and rolled back
  - invalid settings are rejected safely
  - responsive storefront rendering is verified
- Master §8.6: layouts are validated structured configuration, never executable code; drafts and published versions are kept separate. Master §9: search-engine pages must not rely only on browser rendering.

## Inspection (read-only)
- **No storefront exists yet.** `/` still renders CakePHP's welcome page (`PagesController::display('home')`, which 404s when debug is off). `ARCHITECTURE.md` §6 says the storefront rendering approach must be decided before Phase 05; the recommendation there was server-rendered Cake templates.
- **Reusable**:
  - Phase 02: tenant resolution by host; `templates/layout/tenant_state.php` (pages for not found / setting up / unavailable).
  - Phase 03: `Permission` catalog (new permissions appear in the role editor); `AuditLogger`; `_permission` routes; `AuthenticatedApiController`; `SessionStore` / `IdentityLoader`. The staff session cookie uses path `/`, so the storefront can recognise a signed-in admin for preview.
  - Phase 04:
    - `SettingsService` (store name, locale, currency, storefront open/maintenance)
    - `TenantStorage` (`put` / `get` / `delete` / `url` under `<uuid>/`)
    - the `storage` integration's upload limits and allowed types
    - `GET /api/v1/tenant` storefront status
    - SPA navigation list, `Form` fields, `StateViews`, `AuthTestCase`
- **Onboarding** creates a store from a store type's template store. It clones the template's database and copies its S3 folder (`TenantMigrationCompletionService`). Theme settings and published versions kept in the store database are therefore cloned with it. If asset paths are stored relative to `<uuid>/`, the copied files stay valid. No Onboarding change is needed.
- **Frontend**: one Vite build for the admin SPA (React 19, Bootstrap 5.3 SCSS); no storefront assets yet.

## User decisions (2026-12-04)
| ID | Question | Decision |
|---|---|---|
| P5-D1 | How the storefront is rendered | **PHP pages**: CakePHP server-rendered HTML with Bootstrap. Small React parts only where interaction needs them (later phases). No Node server in production. |
| P5-D2 | Where the theme catalog comes from | **In this repo, all stores**: each theme is platform code shipped with deployments (a manifest of allowed settings, templates and styles). Every store can pick any active theme. Plan-based limits may come later. |
| P5-D3 | Starter themes | **Two original themes**: a classic retail layout and a minimal one. |
| P5-D4 | Logo / favicon | **Upload** into the store's own folder in the platform bucket, using the Phase 04 storage limits. Without a configured bucket the upload says "storage not configured". |

## Plan written (2026-12-04)
- First version of [PHASE_05_PLAN.md](PHASE_05_PLAN.md): one "theme" = templates + settings (incl. colors).

## Feedback: layouts vs themes (2026-12-04)
- User: "in the future, keep the scope of increasing number of themes and Layouts options. I consider themes are different color combinations and Layouts are completely separate design structures. So One layout may have multiple themes/color combinations."
- Meaning:
  - **Layout**: the page structure (templates, header/footer/navigation structure, sections, responsive behaviour); platform code.
  - **Theme**: a color combination applied to a layout.
  - Both lists must be able to grow without changes to the core.

| ID | Question | Decision |
|---|---|---|
| P5-D5 | Does a theme belong to one layout? | **Shared, a layout may limit**: themes are one platform list usable with every layout; a layout may say which themes suit it, or add its own. |
| P5-D6 | Who creates themes | **Platform + store custom**: the platform ships ready-made themes; a store admin picks one and may adjust it, saving it as the store's own custom theme (draft → publish, history, rollback). |
| P5-D7 | Starter set | **2 layouts (Classic, Minimal) and 4 themes.** |

- P5-D3 ("two starter themes") now reads "two starter layouts", per P5-D7.
- The plan was rewritten around layouts + themes.

## Plan rewritten (2026-12-04)
- [PHASE_05_PLAN.md](PHASE_05_PLAN.md), second version. **Awaiting user approval. No code written.**

## Feedback: previews for choosing (2026-12-04)
- User: "Layout and theme should have resonable preview so admin can choose wisely".
- Added to the plan as §1a:
  - live scaled thumbnails on layout cards (the store's own name and logo, sample content)
  - mini mockups on theme cards, with a contrast badge
  - a try-on preview of any layout + theme with Phone / Tablet / Desktop and "Compare with live", which leaves the draft unchanged
  - the theme editor's preview updates while editing
- It is rendered by a staff-only `GET /__design/preview` route, embedded same-origin only. Sample content appears only in previews.
- No pre-made screenshots, so new layouts and themes get previews automatically.
- **Awaiting user approval. No code written.**

## Approval (2026-12-04)
- User: "approved". The plan (second version + §1a previews) is approved as a whole, including the §11 defaults. Implementation starts; progress in [PHASE_05_IMPLEMENTATION_LOG.md](PHASE_05_IMPLEMENTATION_LOG.md).

## Review feedback: Addendum A (2026-12-04)
- User: "ALL images will be take the aws S3 stettings from the Admin sitesettings parameters in cluding logo. Also the store addresses and locations will be configured in the admin section by the store admin".

| ID | Question | Decision |
|---|---|---|
| P5-D8 | Whose S3 holds store images | **The store's own S3**, configured by the store admin in Settings → Integrations → Media storage: bucket, region, folder, CDN, access key and secret (encrypted, write-only). Used for all store images, including logo and favicon. **Supersedes P4-D2** (platform bucket from `.env`, read-only); the server `.env` bucket is no longer used for stores. |
| P5-D9 | Uploads before S3 is set up | **Blocked with a message** ("Set up media storage first", with a link). The storefront shows the store name instead of a logo. |
| P5-D10 | Locations | All of: the existing addresses screen, plus a **store/branch locator** (map pin, opening hours, "Our stores" page), **pickup/warehouse locations** (data now, used by Phases 13/16/18), and **choosing which addresses show on the storefront**. |

- Plan: [PHASE_05_ADDENDUM_A_PLAN.md](PHASE_05_ADDENDUM_A_PLAN.md). **Awaiting user approval. No code written.**

## Addendum A approval (2026-12-04)
- User: "approved". [PHASE_05_ADDENDUM_A_PLAN.md](PHASE_05_ADDENDUM_A_PLAN.md) is approved as a whole, including its defaults. Progress in the implementation log, section "Addendum A".
