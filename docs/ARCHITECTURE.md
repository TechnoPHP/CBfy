# Architecture — Ecommerce Application

Status legend: **Implemented** (code + tests exist) · **Planned** (designed, not built) · **Deferred** (intentionally postponed).

## 1. Context

Two separate applications (master requirements §3):

| Application | Repository | Responsibility |
|---|---|---|
| SaaS Onboarding & Platform Management | `htdocs/onboardai-cake` | Registration, plans, billing, tenant provisioning, tenant registry (`master.tenants`), DNS/CDN |
| **Ecommerce Application** (this repo) | `htdocs/shopify` | Storefronts, store administration, all tenant commerce |

They talk only through authenticated, versioned server-to-server APIs (Planned, Phase 02+). The ecommerce app must keep serving storefronts if the onboarding admin UI is down.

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
  Controller/           HTML controllers (SpaController, Pages)
  Error/                ErrorCode, ApiException, ApiErrorMapper, AppExceptionRenderer
  Http/                 ApiResponse (envelope)
  Log/Formatter/        RedactingJsonFormatter
  Middleware/           RequestIdMiddleware, HostHeaderMiddleware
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
RequestIdMiddleware → ErrorHandlerMiddleware → HostHeaderMiddleware → AssetMiddleware
  → BodyParserMiddleware → RoutingMiddleware → [scope middleware: csrf on web routes]
  → Controller (thin) → Service → (ORM/DB)
```

- `/api/v{n}/*`: JSON only, standard envelope, errors rendered by `AppExceptionRenderer`.
- `/admin`, `/admin/*`: HTML shell, React SPA mounts in `#admin-root`.
- Planned (Phase 02): TenantResolutionMiddleware after HostHeader. It resolves tenant from host via the trusted registry and opens a request-scoped tenant connection.
- Planned (Phase 03): Authentication/Authorization middleware.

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
- Admin is a client-rendered SPA. **Storefront rendering for SEO is not decided yet** (Planned, before Phase 05). Recommended: server-rendered Cake templates with React islands, since master §9 forbids relying only on client rendering for SEO pages.

## 7. Operational

- Logs: JSON lines with `request_id`, secrets redacted (file or stdout).
- Health: `/api/v1/health/live`, `/api/v1/health/ready`.
- Background jobs/queues: Deferred (no consumer yet). Must carry a trusted tenant reference (master §4).
- Caching: Cake file cache (default). Redis: Deferred (extension not installed locally).
