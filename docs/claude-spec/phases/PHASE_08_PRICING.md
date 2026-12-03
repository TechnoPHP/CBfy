# Phase 08 — Flexible Pricing Engine

**Project:** Multi-Tenant Ecommerce SaaS Platform  
**Phase:** 08 of 25  
**Status:** Planned — not implemented  
**Primary stack:** CakePHP 5.x, React.js, Bootstrap, MySQL/MariaDB

## 1. Claude Code operating instructions

Read `MASTER_REQUIREMENTS.md` and `README_CLAUDE_CODE.md` before implementing this phase. Inspect the current repository and completed phases. Do not assume the codebase matches an idealized structure. Reuse existing working code and conventions.

Implement only this phase. Do not start later phases. Do not mark a feature complete unless code, tests and documentation exist. If a dependency is missing, document it and propose the smallest safe interface or prerequisite; do not invent a fake implementation.

Before coding, produce a plan covering:
- existing components to reuse;
- files/modules to add or change;
- database migrations and relationships;
- API endpoints and authorization;
- frontend screens and states;
- tests;
- risks, assumptions and decisions requiring approval.

Wait for approval of the plan before substantial code changes.

## 2. Objective and scope

### Objective
Create a centralized pricing engine supporting multiple commercial models without hard-coding only monthly and weekly pricing.

### Dependencies
Phases 01–04 and 07; coordinate customer/B2B extension points for Phase 10.

### Scope
- Base selling price, cost/purchase price, compare-at price and sale price.
- Retail, wholesale/dealer, customer/company-specific, quantity/volume/tier/contract pricing.
- Weekly, monthly, rental and future term-based pricing models.
- Currency, effective dates, quantity thresholds, customer eligibility, product scope and priority.
- Pricing resolver service and normalized price breakdown.
- Storefront display configuration for product detail and listing pages.
- Price history and audit.
- Prevent browser-submitted prices from becoming authoritative.
- **Percentage markup rules (user request CR-01, 2026-12-03):** a store admin can assign a markup in percent to an **individual product**, to a **whole brand** or to a **whole category**. The selling price is derived from the product's cost price plus the markup. Rules have a documented priority (see open questions in `docs/IMPLEMENTATION/CHANGE_REQUESTS.md`, CR-01), are permission-controlled, audited and covered by the resolver's price breakdown.

### Acceptance criteria
- Resolver selects the correct eligible price deterministically.
- Conflicting rules have documented priority.
- Expired/future rules behave correctly.
- Dealer/customer-specific pricing is isolated and authorized.
- Price breakdown can be explained and tested.
- API returns display and calculation data without exposing internal cost to unauthorized users.
- CR-01: a markup set on a product, on its brand or on its category produces the expected selling price; when several apply, the documented priority decides; the breakdown shows which markup was used; changing a markup is audited and only allowed with the pricing permission.

## 3. Cross-cutting requirements

- Preserve strict tenant isolation.
- Enforce permissions on the backend.
- Validate all input server-side.
- Keep controllers thin and business logic in services/domain components.
- Use migrations for schema changes.
- Use transactions for multi-record business operations.
- Make retryable operations idempotent.
- Do not expose secrets or internal credentials.
- Add structured logging without sensitive data.
- Keep UI responsive and accessible.
- Follow the master requirements for API, security and documentation conventions.

## 4. Required implementation artifacts

Claude Code must identify and implement the applicable artifacts for this phase:
- Database migrations, indexes, constraints and rollback.
- CakePHP tables/entities, validators, policies and services.
- Versioned API endpoints and documented request/response examples.
- React screens, reusable components, forms, tables and loading/error/empty states.
- Unit, integration, API, authorization and tenant-isolation tests as applicable.
- Module documentation and updates to `/docs/IMPLEMENTATION/PHASE_TRACKER.md`.

Do not create unnecessary tables or duplicate existing entities. Confirm actual existing schema before writing migrations.

## 5. Testing and acceptance

Use the phase-specific acceptance criteria above, plus:
- Existing regression tests continue to pass.
- Migrations apply successfully on a clean development database.
- Relevant rollback is tested where safe.
- Frontend production build succeeds.
- No critical authorization, tenant isolation or data-integrity issue remains.
- Known limitations and deferred work are explicitly documented.

## 6. Completion report

At the end, provide:
1. Summary of implemented functionality.
2. Files created and modified.
3. Migrations and schema changes.
4. APIs and permissions implemented.
5. Frontend screens/components implemented.
6. Tests and exact results.
7. Outstanding issues, limitations and deferred items.
8. Dependencies for the next phase.
9. Confirmation that no later phase was started.

Update the phase tracker. Stop and wait for approval before moving to the next phase.
