# Phase 01 — Inspection Log

Running record of the Phase 01 inspection and planning work. Entries are appended as work happens.
Status: **Planning — no application code written.**

---

## 2026-12-02 — Session 1: inspection

### 1. Spec documents read
| File | Notes |
|---|---|
| `docs/claude-spec/README_CLAUDE_CODE.md` | Read in full. |
| `docs/claude-spec/MASTER_REQUIREMENTS.md` | Read in full. |
| `docs/claude-spec/PHASE_TEMPLATE.md` | Read in full. |
| `docs/phases/PHASE_01_FOUNDATION.md` | Read in full. **Location differs from README**: README expects `docs/claude-spec/phases/`, actual is `docs/phases/`. |

### 2. Repository state (`htdocs/shopify`)
- Contains **only** `docs/` (spec + 25 phase briefs). No `composer.json`, `package.json`, `src/`, `config/`, tests, CI or deployment files.
- **Not a git repository.** Master requirements §5 require version control.
- Conclusion: Phase 01 is a greenfield scaffold, not a refactor. "Existing working functionality remains intact" applies to sibling projects and the shared Apache/MySQL setup, not to this folder.

### 3. Local toolchain
| Tool | Found | Notes |
|---|---|---|
| PHP (CLI) | 8.4.3 ZTS x64, `D:\Installations\php84` | Extensions present: intl, mbstring, pdo_mysql, openssl, sodium? (not listed), fileinfo, gd, zip, curl, bcmath. **No redis, no xdebug/pcov** (no coverage reports). |
| PHP 7.4 | `D:\Installations\php74` | Apache can load either via `-D php7` / `-D php8`. New app needs `php8`. |
| Composer | 2.8.5 | |
| Node / npm | 24.18.1 / 11.16.0 | Suitable for Vite + React. |
| MySQL | Community Server 8.4.0, service running | MariaDB not installed. |
| Apache | 2.4.62 (Apache Lounge), mod_rewrite on | Vhosts in `conf/extra/httpd-vhosts.conf`; pattern `<name>.local` → `htdocs/<project>/webroot`. |
| Git | 2.47.1 | |
| Docker / gcloud | Not installed | Affects CI/deployment parity with GCP. |

### 4. Sibling projects relevant to this one
| Project | Stack | Relevance |
|---|---|---|
| `onboardai-cake` (vhost `enrollnow.local`) | CakePHP 5.4.2, PHP ≥8.2, cakephp/authentication ^3, migrations ^5, queue ^2.3, PHPUnit 11–13, phpstan/psalm/phpcs configs | **This is Application A (SaaS Onboarding)** from master requirements §3. Conventions here (phpcs, phpstan, migrations, docs style) are the best house style to reuse. |
| `vacdo` | CakePHP 5.4, authentication ^4.2, authorization ^3.5, Bootstrap 5.3.8 (npm, synced to webroot) | Shows Bootstrap-via-npm convention. No React. |
| `ecom` | Symfony (PHP ≥7.1), Webpack Encore | Older ecommerce attempt, unrelated stack. Not reused. |

### 5. Onboarding app — tenant provisioning contract (read-only inspection)
Source: `onboardai-cake/docs/08-services-tenant-provisioning.md`, `02-database-schema.md`, `src/Model/Table/TenantsTable.php`, `src/Service/TenantDBCloneService.php`.

- **Tenant registry** lives in a separate `master` connection, table `tenants`: `uuid`, `front_url`, `demo_url`, `cdn_folder`, `db` (JSON with per-tenant host/db/user/password + read/write hosts), `env` (JSON), `status` enum 1–8 (1 Initialized … 4 Demo, 6 Live, 7 Terminated, 8 Error).
- **Tenant DB naming**: derived from store slug → `<slug>_db`, user `<slug>_user`. **Differs from master spec example `ecommerce_tenant_0001`.**
- **Privileges**: provisioning runs `GRANT ALL PRIVILEGES` for the tenant user. Master spec §4 requires restricted runtime credentials → conflict to resolve before Phase 02.
- **Tenant schema creation** happens in one of two ways:
  1. clone (mysqldump) of a template tenant DB (`store_types.tenant_store_uuid`), then
  2. HTTP POST to an external "tenant service": `{tenant_service_url}/admin/tenant/setup` (header `store-uuid`; sends owner name/email/hashed password, store name, `source_db_uuid`), and `/admin/tenant/user/update` for owner credential sync.
  → The Ecommerce Application is almost certainly the intended receiver of these calls. Its own CakePHP migrations must become the source of truth for tenant schema, otherwise clone-from-template and migrations will drift.
- **Domain → tenant lookup cache**: onboarding writes Redis keys `tenant:<host>` containing `{status, env, live_url, demo_url, db}` (db includes credentials). The Cake port has no redis extension locally; file cache is default.
- These are **Phase 02/03 concerns**; recorded here only so Phase 01 conventions (config layout, connection naming, internal API auth) don't block them.

### 6. Decisions pending (see plan)
Tracked in `PHASE_01_PLAN.md` §"Decisions requiring approval".

### 7. Further toolchain / convention checks
- PHP `sodium` extension **not loaded**, opcache off (CLI). Sodium will be needed in Phase 02 for encrypting tenant credentials at rest → recommend enabling now (php.ini change, user's call).
- `onboardai-cake` QA conventions to mirror: PHPStan level 8 (`src/`), PHPCS `CakePHP` ruleset, composer scripts `test`, `cs-check`, `cs-fix`, `check`; GitHub Actions workflows + dependabot present (`.github/workflows`).
- Onboarding middleware: `HostHeaderMiddleware`, custom `AuthorizationMiddleware`; internal API under `Api` prefix (`TenantDnsController`, `TenantMigrateController`).
- MySQL connectivity for this app **not tested**: no credentials exist for this project yet and other projects' credentials were deliberately not reused.

### 8. Output
- Plan written to `docs/IMPLEMENTATION/PHASE_01_PLAN.md`. Awaiting user approval. No code written.

### 9. User decisions received
D2 = `shopify.local`; D3 = user runs SQL; D4 = `idempotency_keys`; D6 = TypeScript. Recorded in `PHASE_01_PLAN.md` §13. Waiting on overall plan approval (and D1/D5/D8).
