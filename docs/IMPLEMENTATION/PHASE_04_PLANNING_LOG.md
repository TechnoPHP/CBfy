# Phase 04 — Planning Log

Running record of Phase 04 (tenant administration & store configuration) planning. No code until the plan is approved.

## 2026-12-03 — Start
- User: "start Phase 04". Phase 03 complete and approved (commits up to `43d4099`; Phase 03 completion docs and CR-01 not committed yet).
- Read `docs/claude-spec/phases/PHASE_04_TENANT_ADMIN.md` in full. Scope:
  - admin dashboard shell and permission-aware navigation;
  - store profile (business name, contacts, addresses, support), storefront operational status, locale, time zone, default currency;
  - tenant settings service + API and configuration change audit;
  - Site Settings grouped by integration: AWS S3 / media storage, SMTP, Google Maps, Google Analytics, future integrations;
  - mandatory secret rules (never back to the browser, never in logs/audits, encrypted or referenced with keys outside the database, masked status, replace-secret workflow, safe connection tests).
- Acceptance: tenant A only reads/updates its own settings; secrets never returned, logged or audited; S3 config identifies the approved bucket and tenant prefix; SMTP saved and safely tested; Maps/Analytics identifiers handled as public vs private correctly; extensible; regressions pass.

## Inspection (read-only)
- **Reusable**: Phase 02 `CredentialCipher` (libsodium secretbox, `v1:` key id, key from env) for secrets at rest; Phase 03 `Permission` catalog / `RoleService` (new permissions appear in the role editor), `AuditLogger` (tenant `audit_events`, drops secret-looking keys), `AuthenticatedApiController`, `_permission` routes, SPA `useAuth().can()`, `RequirePermission`, `Form`/`StateViews`, `AuthTestCase` for real tenant-DB tests.
- **Admin SPA**: `AdminLayout` has a top navbar (System status, Store admins, Roles); no dashboard yet (`/` redirects to `/system`).
- **Email**: one global transport (`MAIL_TRANSPORT` file/smtp) used by `AuthMailer`; no per-store SMTP yet.
- **Storage**: the ecommerce app has no AWS SDK and no storage service. Onboarding (`S3Service`, `TenantMigrationCompletionService`) uses one shared bucket per platform (`stores.cdn_bucket` = `demo-jeru1` for delta) and copies template files to the folder `<store uuid>/`; this bucket/folder is **not** pushed to the ecommerce registry. The brief's example prefix is `tenants/{tenant_uuid}/`.
- **Status**: the platform-level store status (provisioning/active/suspended/terminated) is owned by Onboarding via the registry (Phase 02); a store-controlled storefront status (e.g. maintenance) does not exist yet.
- **Storefront**: there is no storefront yet (Phases 05–06), so Maps/Analytics settings are stored and validated now and used when storefront pages exist.
- No `site_settings` / integration tables exist in the tenant schema.

## User decisions (2026-12-03)
| ID | Question | Decision |
|---|---|---|
| P4-D1 | Where store secrets live | **Encrypted in the store's own database** (libsodium; key only in the server environment, like Phase 02 DB passwords). Behind an interface so GCP Secret Manager can replace it in production later. |
| P4-D2 | Media storage model | **Platform bucket, read-only for the store**: one platform bucket configured on the server; the store admin sees bucket, region and folder read-only and sets only upload limits / delivery options. No AWS secrets in store settings. |
| P4-D3 | Folder layout | **Keep Onboarding's `<store uuid>/`** (matches files Onboarding already copies, e.g. delta); subfolders `products/`, `categories/`, `cms/`, … inside it. |
| P4-D4 | Who manages settings | **Grantable by the Super Admin**: new permissions appear in the role editor; Super Admin always has them. |
| P4-D5 | Which emails use the store's SMTP | **All store emails** when the store's SMTP is enabled and its last test passed; otherwise the platform's default mail setup. |
| P4-D6 | Platform super admin access | **No, store only for now** (Onboarding keeps its Store admins / Store roles tabs). |

## Plan written (2026-12-03)
- `PHASE_04_PLAN.md`. **Awaiting user approval. No code written.**

## Approval (2026-12-03)
- User: "approved". Plan approved as a whole, including the `aws/aws-sdk-php` dependency and the §9 defaults. Implementation starts; progress in [PHASE_04_IMPLEMENTATION_LOG.md](PHASE_04_IMPLEMENTATION_LOG.md).
