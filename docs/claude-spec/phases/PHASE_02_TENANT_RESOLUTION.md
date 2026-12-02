# Phase 02 — Tenant Resolution and Database Connection Manager

**Project:** Multi-Tenant Ecommerce SaaS Platform  
**Phase:** 02 of 25  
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
Implement secure hostname-based tenant resolution and isolated database connection selection.

### Dependencies
Phase 01. Coordinate with the separate SaaS Onboarding Application's tenant registry/API contract.

### Scope
- Define a trusted tenant registry client/interface.
- Resolve tenant from validated request hostname/custom domain.
- Validate domain ownership/registry status and tenant operational status.
- Build request-scoped TenantContext.
- Build tenant database connection manager using restricted per-tenant credentials.
- Safely cache registry metadata with explicit TTL/invalidation strategy.
- Handle unknown, suspended, provisioning and unavailable tenants.
- Ensure long-running workers/jobs explicitly establish and clear tenant context.
- Add connection cleanup and prevent context leakage between requests.

### Security requirements
Never accept tenant ID, database name or credentials from browser-controlled headers/query/body. Never use global DB admin credentials for tenant runtime access. Never return credentials to frontend.

### Deliverables
Tenant resolution middleware/service, registry client contract, connection manager, configuration, tests and sequence diagram.

### Acceptance criteria
- Two test tenants resolve to different databases.
- Unknown domains are rejected.
- Suspended tenants follow defined policy.
- Cross-tenant request/context leakage tests pass.
- Registry outage behaviour is documented and safe.
- No tenant secrets appear in logs or responses.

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
