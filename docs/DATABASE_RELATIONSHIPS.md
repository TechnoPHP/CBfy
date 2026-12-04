# Database Relationships

Status: **Phase 03**: core DB `tenants` 1—n `tenant_domains` (Phase 02); tenant DB authentication tables (Phase 03, second diagram).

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

## Tenant database (Phase 03)

Every `tnt_*` database has the same tables; there are no links between tenant databases. Staff and customer tables are deliberately **not** related to each other (decision P3-D6: fully separate systems; the same email may appear in both).

```mermaid
erDiagram
    roles ||--o{ role_permissions : "grants (CASCADE)"
    roles ||--o{ staff_users : "one role per admin (RESTRICT)"
    staff_users ||--o{ staff_auth_tokens : "invitation / reset (CASCADE)"
    staff_users ||--o{ staff_sessions : "signed-in sessions (CASCADE)"
    customers ||--o{ customer_auth_tokens : "reset / verification (CASCADE)"
    customers ||--o{ customer_sessions : "signed-in sessions (CASCADE)"
    roles {
        int id PK
        varchar code UK
        bool is_system
    }
    role_permissions {
        int role_id PK,FK
        varchar permission PK "code from App\Auth\Permission"
    }
    staff_users {
        bigint id PK
        char uuid UK
        varchar email UK
        varchar status "invited|active|disabled"
        int role_id FK
    }
    customers {
        bigint id PK
        char uuid UK
        varchar email UK
        varchar status "pending_verification|active|disabled"
    }
    staff_auth_tokens {
        bigint id PK
        bigint staff_user_id FK
        char token_hash UK "sha256"
        varchar purpose
    }
    customer_auth_tokens {
        bigint id PK
        bigint customer_id FK
        char token_hash UK "sha256"
        varchar purpose
    }
    staff_sessions {
        char id PK "sha256 of cookie"
        bigint staff_user_id FK
        varchar tenant_uuid
    }
    customer_sessions {
        char id PK "sha256 of cookie"
        bigint customer_id FK
        varchar tenant_uuid
    }
    audit_events {
        bigint id PK
        varchar actor_type
        varchar actor_ref "no FK: staff, customer or Onboarding id"
        varchar action
    }
```

`audit_events.actor_ref` / `target_id` are deliberately not foreign keys: the log must survive the accounts it mentions and can name actors from outside the store (the platform super admin).

## Tenant database (Phase 04)

`site_settings`, `business_addresses` and `integration_configurations` are standalone (no foreign keys): settings and integrations are keyed by code; their history is in `audit_events` (`target_type` `settings` / `address` / `integration`, `target_id` = id or integration code).

## Tenant database (Phase 05)

- `store_themes`, `design_drafts`, `design_publications` and `storefront_assets` are standalone (no foreign keys).
- Layouts and platform themes are code (files), referenced by code.
- Store themes are referenced by uuid (`theme_source = store`).
- Images are referenced by id inside the JSON `layout_settings`. The asset service refuses to delete an image that a draft or publication references.
- Publications keep a snapshot of the colors, so they never depend on a theme still existing.

## Tenant database (Phase 06)

- `page_versions.page_id` → `pages.id` (FK, cascade: versions belong to their page; pages are archived, not deleted).
- `menu_items.menu_id` → `menus.id` and `menu_items.parent_id` → `menu_items.id` (FKs, cascade: removing an item removes its sub-items).
- `menu_items.page_id`, `redirects.page_id`, `contact_messages.page_id`, `newsletter_subscribers.source_page_id`, `pages.featured_media_id`: plain references, no FK (a missing page or image is handled at render time).
- Page content (JSON) references images by id and other pages by **uuid**; `media_usages` indexes the image references for the delete rule.
- `pages.created_by` / `updated_by`, `page_versions.published_by`: staff ids, no FK (as in Phases 04–05).
