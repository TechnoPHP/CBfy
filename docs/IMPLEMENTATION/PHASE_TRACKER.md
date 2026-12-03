# Phase Tracker

Statuses: Not started · Planning · Plan approved · In progress · **Awaiting review** · Complete (user-approved).
A phase is Complete only after the user reviews the completion report and approves (master §13).

| Phase | Scope | Status | Plan | Record |
|---|---|---|---|---|
| 01 | Foundation & repository architecture | **Complete** (implemented and user-approved 2026-12-02; CI green on acc8f77) | [PHASE_01_PLAN.md](PHASE_01_PLAN.md) | [PHASE_01_RECORD.md](PHASE_01_RECORD.md), [log](PHASE_01_IMPLEMENTATION_LOG.md) |
| 02 | Tenant resolution & tenant DB connection manager | **Planning** (plan awaiting approval) | [PHASE_02_PLAN.md](PHASE_02_PLAN.md) | [planning log](PHASE_02_PLANNING_LOG.md) |
| 03 | Authentication & authorization | Not started | | |
| 04 | Tenant administration & store configuration | Not started | | |
| 05 | Theme management | Not started | | |
| 06 | CMS & visual page builder | Not started | | |
| 07 | Product & catalog | Not started | | |
| 08 | Pricing engine | Not started | | |
| 09 | Discount engine | Not started | | |
| 10 | Customer & B2B management | Not started | | |
| 11 | Tax management & calculation | Not started | | |
| 12 | Promotion & campaign management | Not started | | |
| 13 | Cart & checkout | Not started | | |
| 14 | Order management | Not started | | |
| 15 | Payment integration | Not started | | |
| 16 | Inventory & warehouse | Not started | | |
| 17 | Procurement | Not started | | |
| 18 | Shipping & logistics | Not started | | |
| 19 | Returns, refunds & warranty | Not started | | |
| 20 | Marketing & SEO | Not started | | |
| 21 | POS | Not started | | |
| 22 | Analytics & reporting | Not started | | |
| 23 | Notifications & automation | Not started | | |
| 24 | External integrations | Not started | | |
| 25 | Advanced enterprise & hardening | Not started | | |

## Cross-phase open items

| Item | Raised | Needed by |
|---|---|---|
| Tenant DB naming, per-tenant DB users (DML vs DDL), credential storage, schema source of truth, signed onboarding→ecommerce API, host validation (R1–R6) | Phase 01 | Phase 02 plan |
| Storefront rendering strategy for SEO (server-rendered + React islands recommended) | Phase 01 | Before Phase 05 |
| Public product name / domains (avoid "Shopify" trademark) | Phase 01 | Before any public launch |
| README path mismatch: the README mentions `docs/claude-spec/IMPLEMENTATION/PHASE_TRACKER.md`, master §14 says `docs/IMPLEMENTATION/`. The master wins; the tracker lives here. | Phase 01 | — |
