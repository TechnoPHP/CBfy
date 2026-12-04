# Phase Tracker

Statuses: Not started · Planning · Plan approved · In progress · **Awaiting review** · Complete (user-approved).
A phase is Complete only after the user reviews the completion report and approves (master §13).

| Phase | Scope | Status | Plan | Record |
|---|---|---|---|---|
| 01 | Foundation & repository architecture | **Complete** (implemented and user-approved 2026-12-02; CI green on acc8f77) | [PHASE_01_PLAN.md](PHASE_01_PLAN.md) | [PHASE_01_RECORD.md](PHASE_01_RECORD.md), [log](PHASE_01_IMPLEMENTATION_LOG.md) |
| 02 | Tenant resolution & tenant DB connection manager | **Complete** (implemented and user-approved 2026-12-03; incl. Onboarding app changes; CI pending push) | [PHASE_02_PLAN.md](PHASE_02_PLAN.md) | [PHASE_02_RECORD.md](PHASE_02_RECORD.md), [planning log](PHASE_02_PLANNING_LOG.md), [implementation log](PHASE_02_IMPLEMENTATION_LOG.md) |
| 03 | Authentication & authorization | **Complete** (implemented and user-approved 2026-12-03, incl. Addenda A/B role management and Onboarding app changes; CI green on 3fa5ae6) | [PHASE_03_PLAN.md](PHASE_03_PLAN.md) | [PHASE_03_RECORD.md](PHASE_03_RECORD.md), [planning log](PHASE_03_PLANNING_LOG.md), [implementation log](PHASE_03_IMPLEMENTATION_LOG.md) |
| 04 | Tenant administration & store configuration | **Complete** (implemented 2026-12-03, user-approved 2026-12-04; committed in 6f61c32; CI pending push) | [PHASE_04_PLAN.md](PHASE_04_PLAN.md) | [PHASE_04_RECORD.md](PHASE_04_RECORD.md), [planning log](PHASE_04_PLANNING_LOG.md), [implementation log](PHASE_04_IMPLEMENTATION_LOG.md) |
| 05 | Theme management (layouts & themes) | **Complete** (implemented 2026-12-04 incl. Addendum A: store-owned S3, locations; user-approved 2026-12-04; committed in dd24ace) | [PHASE_05_PLAN.md](PHASE_05_PLAN.md) | [PHASE_05_RECORD.md](PHASE_05_RECORD.md), [planning log](PHASE_05_PLANNING_LOG.md), [implementation log](PHASE_05_IMPLEMENTATION_LOG.md) |
| 06 | CMS & visual page builder | **Complete** (implemented 2026-12-04 incl. CR-03 menu engine; user-approved 2026-12-04; committed in e879a8c; CI pending push) | [PHASE_06_PLAN.md](PHASE_06_PLAN.md) | [PHASE_06_RECORD.md](PHASE_06_RECORD.md), [planning log](PHASE_06_PLANNING_LOG.md), [implementation log](PHASE_06_IMPLEMENTATION_LOG.md) |
| 07 | Product & catalog | Not started | | |
| 08 | Pricing engine | Not started (includes change request CR-01: percentage markup by product, brand or category; see [CHANGE_REQUESTS.md](CHANGE_REQUESTS.md)) | | |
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
| ~~Tenant DB naming, per-tenant DB users, credential storage, schema source, signed API, host validation (R1–R6)~~ resolved in Phase 02 (TENANT_ARCHITECTURE.md §7) | Phase 01 | done |
| Onboarding: full replacement of template-clone / tenant-setup schema path by ecommerce migrations | Phase 02 (P2-D5) | before production onboarding |
| Onboarding: `TenantService::buildDb()` stores its own DB credentials as placeholder in `tenants.db` | Phase 02 | before production |
| ~~Storefront rendering strategy for SEO~~ resolved in Phase 05 (P5-D1: server-rendered CakePHP pages; STOREFRONT.md §1) | Phase 01 | done |
| Public product name / domains (avoid "Shopify" trademark) | Phase 01 | Before any public launch |
| README path mismatch: the README mentions `docs/claude-spec/IMPLEMENTATION/PHASE_TRACKER.md`, master §14 says `docs/IMPLEMENTATION/`. The master wins; the tracker lives here. | Phase 01 | — |
