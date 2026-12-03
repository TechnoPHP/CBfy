# Database Relationships

Status: **Phase 02**: one relationship in the core DB (`tenants` 1—n `tenant_domains`). Tenant databases have no business tables yet.

## Rules for adding relationships

- Declare every relationship twice: as a foreign key in the migration and as an association in the Table class.
- Choose `ON DELETE` deliberately: RESTRICT for business/financial records, CASCADE only for owned child rows with no independent meaning, SET NULL only when the child stays valid without the parent.
- **No cross-database foreign keys.** Core ↔ tenant and tenant ↔ registry links are by opaque identifiers validated in application code.
- **No relationship ever spans two tenants.**
- Orders and other financial records keep snapshots of referenced data (master §8.4); they don't rely on live joins to catalog/pricing rows.

## Diagram

```mermaid
erDiagram
    tenants ||--o{ tenant_domains : "has hosts (FK RESTRICT)"
    tenants {
        bigint id PK
        varchar uuid UK "Onboarding uuid"
        varchar db_name UK "tnt_<websitename>[_N]"
        varchar status
    }
    tenant_domains {
        bigint id PK
        bigint tenant_id FK
        varchar host UK "globally unique"
        bool is_primary
        bool is_active
    }
    idempotency_keys {
        bigint id PK
        varchar scope "e.g. registry.push"
        varchar idempotency_key
    }
```

`tenants.db_name` points to a **separate database** (`tnt_*`); that link is by name in application code (no cross-database FK).
