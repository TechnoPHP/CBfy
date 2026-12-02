# Phase 11 — Tax Management and Calculation Engine

**Project:** Multi-Tenant Ecommerce SaaS Platform  
**Phase:** 11 of 25  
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
Implement tenant tax settings, registrations, nexus records, local rule support and independent provider calculation with safe fallback.

### Dependencies
Phases 01–04, 07–10. Checkout integration occurs in Phase 13; order snapshots are finalized in Phase 14.

### Scope
- Tenant tax settings and calculation modes: `manual_rules`, `provider_only`, `manual_with_provider_fallback`, `provider_with_manual_backup`.
- Registrations and nexus records.
- Jurisdiction model: country, state, county, city and special district.
- Product tax categories and provider tax codes.
- Customer exemption/resale certificate validation.
- Shipping taxability inputs.
- Local tax rule engine with effective dates and completeness validation.
- Provider interface/adapters; evaluate TaxJar, Avalara and Stripe Tax before selecting a provider.
- Provider credentials securely stored; never exposed to browser.
- Fallback resolver and controlled failure policy: block checkout, manual review or approved validated backup.
- Calculation audit, provider logs and normalized jurisdiction-level result.

### Mandatory calculation logic
Use local rules only if complete, validated and applicable. If incomplete/unsupported, use provider when configured. If no reliable result, follow explicit failure policy. Do not assume missing city tax means state-only tax, missing state tax means country tax, or missing configuration means zero tax. Distinguish valid zero, exempt/non-taxable, no collection obligation, missing rule, invalid address and provider error.

### Acceptance criteria
- All calculation modes are tested.
- Provider fallback reason is recorded.
- Provider errors cannot silently become zero tax.
- Exemption and product tax classifications are passed correctly.
- Jurisdiction breakdown is normalized.
- Historical calculation can be reconstructed from stored snapshot/references.
- Provider capability limitations are documented.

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
