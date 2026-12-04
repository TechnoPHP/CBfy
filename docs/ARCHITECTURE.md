# Architecture — Ecommerce Application

Status legend: **Implemented** (code + tests exist) · **Planned** (designed, not built) · **Deferred** (intentionally postponed).

## 1. Context

Two separate applications (master requirements §3):

| Application | Repository | Responsibility |
|---|---|---|
| SaaS Onboarding & Platform Management | `htdocs/onboardai-cake` | Registration, plans, billing, tenant provisioning, tenant registry (`master.tenants`), DNS/CDN |
| **Ecommerce Application** (this repo) | `htdocs/shopify` | Storefronts, store administration, all tenant commerce |

They talk only through authenticated, versioned server-to-server APIs: Phase 02 implements the HMAC-signed tenant registry push ([REGISTRY_CONTRACT.md](REGISTRY_CONTRACT.md)). The ecommerce app must keep serving storefronts if the onboarding admin UI is down.

## 2. Stack (Implemented, Phase 01)

| Layer | Choice | Version |
|---|---|---|
| Runtime | PHP | ≥ 8.2 (8.4.3 locally) |
| Backend | CakePHP | 5.4.5 |
| Migrations | cakephp/migrations | 5.2.6 |
| DB | MySQL | 8.4 (MariaDB compatible by design, not tested) |
| Frontend | React + TypeScript (strict) | 19.3 / 7.0 |
| Build | Vite | 8.4 |
| UI | Bootstrap (npm, Sass) | 5.3.9 |
| Routing (SPA) | react-router | 7 |
| Tests | PHPUnit / Vitest + Testing Library | 13 / 5 |
| Static analysis | PHPStan L8, PHPCS (CakePHP), oxlint, tsc | |

Decision record: `docs/ADR/0001-foundation-stack.md`.

## 3. Repository layout

```text
config/                 app.php (env-driven), routes.php, Migrations/ (core), Migrations/Tenant/ (tenant)
src/
  Application.php       middleware + DI container
  Core/                 EnvironmentGuard, RequestContext (cross-cutting, framework-light)
  Controller/Api/V1/    versioned JSON controllers (thin)
  Controller/Api/Internal/V1/  signed server-to-server endpoints (platform host only)
  Controller/           HTML controllers (SpaController, Pages)
  Error/                ErrorCode, ApiException, ApiErrorMapper, AppExceptionRenderer
  Http/                 ApiResponse (envelope)
  Log/Formatter/        RedactingJsonFormatter
  Middleware/           RequestIdMiddleware, TenantResolutionMiddleware, RequestSignatureMiddleware, PlatformHostOnlyMiddleware
  Tenancy/              tenant context, registry (+cache, writer), connection manager, TenantScope, cipher, namer
  Command/              bin/cake tenant provision-dev | migrate | list
  Service/<Module>/     business/application services (Health in Phase 01)
  View/Helper/          ViteHelper
frontend/src/
  app/                  router, layout
  shared/api|ui/        API client, shared state components
  modules/<module>/     one folder per business module (system/ in Phase 01)
tests/TestCase/         mirrors src/
scripts/                sql/ (DB setup), ci/ (secrets check)
deploy/                 web server config snippets
docs/                   this documentation
```

## 4. Request flow (Implemented)

```text
RequestIdMiddleware → ErrorHandlerMiddleware → TenantResolutionMiddleware → AssetMiddleware
  → BodyParserMiddleware → RoutingMiddleware → [scope middleware: csrf on web routes;
    platformHostOnly + signed on /api/internal]
  → Controller (thin) → Service → (ORM/DB)
```

- `/api/v{n}/*`: JSON only, standard envelope, errors rendered by `AppExceptionRenderer`.
- `/admin`, `/admin/*`: HTML shell, React SPA mounts in `#admin-root`.
- Phase 02: `TenantResolutionMiddleware` resolves the store from the `Host` header via the local registry copy, applies the status policy, and prepares a lazy, verified, request-scoped tenant connection; both are cleared in `finally`. Details: [TENANT_ARCHITECTURE.md](TENANT_ARCHITECTURE.md).
- Implemented (Phase 03): route-scoped authentication (store admins on `/api/v1/admin`, customers on `/api/v1/customer`, separate sessions), CSRF on `/api/v1`, authorization (request policy, `_permission` per route). See [AUTH_ARCHITECTURE.md](AUTH_ARCHITECTURE.md).

## 5. Backend conventions

- **Thin controllers**: parse input → call service → `respond()`. No queries or business rules in controllers.
- **Services** live in `src/Service/<Module>/`, are constructed by the DI container (`Application::services()`), and depend on interfaces for anything with external I/O.
- **Errors**: throw `ApiException` (or Cake `HttpException`). Never build error bodies in controllers.
- **No implicit tables**: `allowFallbackClass(false)`; every table has a class.
- **No catch-all routes**: `fallbacks()` removed; every route is explicit.

## 6. Frontend conventions

- All HTTP goes through `shared/api/client.ts`; it parses the envelope and throws `ApiError`.
- Every data screen renders `LoadingState` / `ErrorState` / `EmptyState`.
- Modules own their API wrappers, types and screens under `modules/<name>/`.
- The UI never computes authoritative business values and never sends tenant identifiers.
- Admin is a client-rendered SPA.
- The **storefront is server-rendered CakePHP pages** (decision P5-D1, Phase 05). Small React parts may be added where interaction needs them. See [STOREFRONT.md](STOREFRONT.md) and [STOREFRONT_DESIGN.md](STOREFRONT_DESIGN.md) (layouts = page structures, themes = color combinations).

## 7. Operational

- Logs: JSON lines with `request_id`, secrets redacted (file or stdout).
- Health: `/api/v1/health/live`, `/api/v1/health/ready`.
- Background jobs/queues: Deferred (no consumer yet). Jobs carry the tenant uuid and run inside `TenantScope::run()` (Phase 02).
- Caching: Cake file cache (default). Redis: Deferred (extension not installed locally).

## 8. CMS (Phase 06)

`src/Cms/` holds the CMS domain: `PageService` (drafts, versions, scheduling, archive), `PageContent` (content structure), `Fields/FieldValidator`, `Widgets/WidgetRegistry` (widgets as folders in `storefront/widgets/`), `Menu/` (menus, sources, cache), `RedirectService`, `MediaUsage`, `Forms/` (submissions, guard, inbox), `Render/PageRenderer` (template data, `CatalogFeed` for Phase 07). Controllers stay thin (`Controller/Api/V1/Admin/{Pages,Widgets,Menus,Redirects,Media,Forms}Controller`, `Controller/Storefront/{Pages,PagePreview,Forms}Controller`). The admin SPA module is `frontend/src/modules/cms/` (the page builder is a lazy-loaded chunk). See [CMS.md](CMS.md).
