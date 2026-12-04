# Phase 13 — Cart and Checkout

**Project:** Multi-Tenant Ecommerce SaaS Platform  
**Phase:** 13 of 25  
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
Implement a secure, server-authoritative cart and checkout flow for B2C and approved B2B scenarios.

### Dependencies
Phases 07–12; integrate pricing, discount, promotion and tax services.

### Scope
- Guest and authenticated carts.
- Add/update/remove items and quantity validation.
- Revalidate product status, price, stock and eligibility on server.
- Customer and shipping address capture/validation.
- Shipping method/rate integration interface.
- Discount/promotion application and recalculation.
- Tax calculation request and normalized result.
- Order review, terms/consent where applicable and checkout confirmation handoff.
- Idempotency for order submission.
- Clear failure handling for tax/shipping/payment dependencies.

### Financial rules
Backend recalculates all totals. Coordinate product pricing, customer pricing, discounts, shipping, tax and final payable amount. Tax treatment of discounts/shipping must follow jurisdiction/provider rules; do not impose one universal formula.

**CR-02 (recorded 2026-12-04):** offer "Collect in store" at the store's active locations with `pickup_available` (Settings → Locations, Phase 05 Addendum A, table `business_addresses`), showing their opening hours. See `docs/IMPLEMENTATION/CHANGE_REQUESTS.md`.

### Acceptance criteria
- Tampered browser totals are ignored/rejected.
- Cart recalculates when product, price, discount, tax or shipping changes.
- Duplicate checkout submission does not create duplicate orders.
- Guest and registered flows work.
- Tax calculation failure follows tenant policy.
- Checkout is tested for B2C and eligible B2B cases.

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
