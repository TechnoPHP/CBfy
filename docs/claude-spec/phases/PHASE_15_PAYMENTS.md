# Phase 15 — Payment Integration

**Project:** Multi-Tenant Ecommerce SaaS Platform  
**Phase:** 15 of 25  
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
Implement a gateway-agnostic payment layer and integrate the first approved payment provider.

### Dependencies
Phases 01–03, 13–14. Provider selection and merchant account requirements must be confirmed.

### Scope
- Payment provider interface and adapter.
- Payment intent/authorization/capture as supported by selected provider.
- One-time payments initially; subscription billing belongs to SaaS platform unless a separate commerce use case is approved.
- Payment attempts, status, transaction references and reconciliation fields.
- Full/partial refunds and voids where supported.
- Signed webhook verification, idempotency, retries and event history.
- Secure hosted/tokenized payment collection; never store PAN/CVV.
- Payment failure and retry policies.

### Acceptance criteria
- Test-mode successful and failed payments work with approved provider.
- Duplicate/out-of-order webhooks are safe.
- Refund state reconciles with order/payment state.
- Secrets are not exposed or logged.
- No raw card data is stored.
- Payment/order transitions are tested.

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
