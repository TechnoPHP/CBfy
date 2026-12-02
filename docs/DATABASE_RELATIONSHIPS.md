# Database Relationships

Status: **Phase 01 has no relationships.** The core database contains one standalone table (`idempotency_keys`). Tenant schemas start in Phase 02.

## Rules for adding relationships

- Declare every relationship twice: as a foreign key in the migration and as an association in the Table class.
- Choose `ON DELETE` deliberately: RESTRICT for business/financial records, CASCADE only for owned child rows with no independent meaning, SET NULL only when the child stays valid without the parent.
- **No cross-database foreign keys.** Core ↔ tenant and tenant ↔ registry links are by opaque identifiers validated in application code.
- **No relationship ever spans two tenants.**
- Orders and other financial records keep snapshots of referenced data (master §8.4); they don't rely on live joins to catalog/pricing rows.

## Diagram

Added when the first related tables exist (Phase 02+).
