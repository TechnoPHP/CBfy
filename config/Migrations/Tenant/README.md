# Tenant database migrations

Schema for **each tenant's own ecommerce database** (master requirements §4).
Empty in Phase 01. Populated from Phase 02 onwards.

- Run against one tenant connection at a time, using that tenant's *migration* credentials
  (never the runtime credentials): `bin/cake migrations migrate --source Migrations/Tenant --connection <tenant_migrator>`.
- The tenant connection manager and the "migrate all tenants" command are Phase 02 deliverables.
- These migrations are the single source of truth for tenant schema. Any template database used
  for provisioning must be built from them (see docs/TENANT_ARCHITECTURE.md, risk R3).
- Never put core/platform tables here, and never put tenant tables in `config/Migrations`.
