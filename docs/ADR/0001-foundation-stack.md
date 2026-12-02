# ADR 0001 — Foundation stack and conventions

- **Status:** Accepted (Phase 01 plan approved 2026-12-02)
- **Context:** Greenfield repository (docs only). Master requirements fix CakePHP 5.x, React, Bootstrap, MySQL/MariaDB, and DB-per-tenant. The sibling Onboarding app uses CakePHP 5.4 with PHPStan L8 and PHPCS.

## Decisions

| # | Decision | Alternatives considered | Reason |
|---|---|---|---|
| 1 | CakePHP 5.4 skeleton, PHP ≥ 8.2 | — | Mandated; same as Onboarding app, so one house style |
| 2 | Single repo: Cake app at root, React in `frontend/` building into `webroot/build/` | Separate frontend repo / separate host | One deploy unit, same-origin API (no CORS, simpler auth/CSRF) |
| 3 | Vite + React 19 + TypeScript strict | JavaScript (user chose TS: D6) | Type-safe API contracts over 25 phases |
| 4 | oxlint (Vite template default) | ESLint | Template default, fast, sufficient; revisit if a needed rule is missing |
| 5 | Bootstrap via npm + Sass | CDN | No third-party runtime dependency; theming via variables later |
| 6 | Versioned REST `/api/v1` with fixed success/error envelope and stable error codes | GraphQL | Master §5 default; simple for integrations |
| 7 | Request id on every request, JSON logs with key-based redaction | Plain text logs | Traceability across services; GCP-ready |
| 8 | Two core DB accounts (runtime DML-only, migrator DDL) | Single account | Master §4 least privilege; same pattern will apply per tenant |
| 9 | Separate migration sets: core vs tenant | One set | Core and tenant schemas have different lifecycles and targets |
| 10 | First migration: `idempotency_keys` (core, platform-level only) | `app_meta`, test-only (user chose: D4) | Real later use (retried platform calls) |
| 11 | `fallbacks()` removed; explicit routes only | Keep skeleton fallbacks | Avoid exposing every controller/action |
| 12 | CSRF on web scope only | Global CSRF | API will use token auth (Phase 03) |
| 13 | Local vhost `shopify.local` | `ecommerce.local` (user chose: D2) | User decision; public product naming to avoid "Shopify" trademark |

## Consequences

- The storefront SEO rendering strategy is still open (master §9): decide before Phase 05/06.
- Tenant connection management, auth and rate limiting build on these conventions in Phases 02–03.
