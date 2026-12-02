# Database Design

## 1. Databases

| Database | Purpose | Status |
|---|---|---|
| `ecommerce_core_dev` / `_test` (core) | Platform-level, **non-tenant** data owned by the ecommerce app (idempotency for platform calls; later: tenant migration bookkeeping, job metadata) | **Implemented** (Phase 01) |
| `ecommerce_tenant_*` (one per tenant) | All tenant business data | **Planned** (Phase 02+) |
| Onboarding `master` registry | Tenant registry, owned by the SaaS Onboarding app | External, read through a trusted interface only (Phase 02) |

Never put tenant business records in the core database.

## 2. Accounts (least privilege)

| Account | Rights | Used by |
|---|---|---|
| `ecom_app` | SELECT/INSERT/UPDATE/DELETE on core dev DB | Runtime (`default` connection) |
| `ecom_migrator` | DDL + DML on core dev and test DBs; no GRANT OPTION, no global privileges | `composer migrate*` (`migrator` connection), PHPUnit fixtures (`test`) |
| Tenant `*_app` / `*_migrator` | Same split per tenant DB | Planned (Phase 02) |

Setup: `scripts/sql/phase01_create_core_databases.sql` (passwords passed as session variables, not stored in the file). CI verifies the runtime user **cannot** run DDL.

## 3. Conventions

- Engine InnoDB, charset `utf8mb4`, collation `utf8mb4_0900_ai_ci`. Connection timezone UTC.
- Table names plural `snake_case`; PK `id` BIGINT UNSIGNED auto-increment (internal), plus a public `uuid` where a record is exposed externally.
- Timestamps `created` / `modified` (CakePHP Timestamp behaviour), DATETIME in UTC.
- Money: DECIMAL(19,4) or integer minor units + currency, decided in Phase 08. Never FLOAT.
- Foreign keys declared in migrations; explicit `ON DELETE` (RESTRICT by default for business data).
- Index names `ix_<table>_<cols>`; unique `uq_<table>_<cols>`; FK `fk_<table>_<col>`.
- Soft delete only where business rules need history (decided per module).

## 4. Migrations

- Core: `config/Migrations/`, run with `composer migrate` (migrator account).
  `composer migrate:rollback`, `composer migrate:status`.
- Tenant: `config/Migrations/Tenant/` (empty until Phase 02), run per tenant with that tenant's migrator connection.
- File name `YYYYMMDDHHMMSS_VerbNoun.php`; prefer reversible `change()`; irreversible migrations must say so in their docblock.
- Every migration is run → rolled back → run again before merge (CI does this for core).
- Review generated SQL before production; never edit an applied migration, add a new one.

## 5. Tables

### `idempotency_keys` (core) — Implemented, Phase 01

Platform-level idempotency (e.g. retried server-to-server calls from the Onboarding app). Not for tenant orders or payments.

| Column | Type | Null | Notes |
|---|---|---|---|
| id | BIGINT UNSIGNED AI | no | PK |
| scope | VARCHAR(64) | no | Operation namespace, e.g. `onboarding.tenant_setup` |
| idempotency_key | VARCHAR(255) | no | Client-supplied key |
| request_hash | CHAR(64) | no | SHA-256 of canonical request; mismatch on replay → 409 `CONFLICT` |
| status | VARCHAR(16) | no | `processing` (default) / `completed` / `failed` |
| response_status | SMALLINT UNSIGNED | yes | Stored HTTP status for replay |
| response_body | JSON | yes | Stored client-safe response for replay; no secrets |
| locked_until | DATETIME | yes | Processing lease (crash recovery) |
| expires_at | DATETIME | no | Cleanup horizon |
| created, modified | DATETIME | no | |

Indexes: PK `id`; unique `uq_idempotency_keys_scope_key (scope, idempotency_key)`; `ix_idempotency_keys_expires_at`.
The service that uses this table and the cleanup job are added with the first consumer.
