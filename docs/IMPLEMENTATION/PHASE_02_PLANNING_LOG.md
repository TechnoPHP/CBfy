# Phase 02 — Planning Log

Running record of Phase 02 (tenant resolution & tenant DB connection manager) planning. No code until the plan is approved.

## 2026-12-02 — Start
- User: "start Phase 02 planning". Phase 01 approved and complete.
- **User decision (naming, resolves R2):** tenant database name pattern **`tnt_<websitename>`**, without the TLD (`.com`, `.in`, …). Example: `mystore.com` → `tnt_mystore`.
- Read `docs/claude-spec/phases/PHASE_02_TENANT_RESOLUTION.md` in full. Acceptance: two tenants resolve to different DBs; unknown domains rejected; suspended-tenant policy; no cross-tenant context leakage; safe, documented registry-outage behaviour; no tenant secrets in logs/responses.

## Inspection (read-only) — onboarding registry and local DBs
- Onboarding `master` connection: database set in its `app_local.php` (credentials, not opened). Its build log says it points at the app DB locally (`enroll_cake`).
- `enroll_cake.tenants` exists (id, uuid varchar(50), front_url, demo_url, cdn_folder, `db` JSON NOT NULL, env JSON, status enum '1'–'8', timestamps) and is **empty**; `stores`, `store_domains`, `store_types` also empty. → No real tenants locally; Phase 02 needs its own two dev/test tenants.
- Only schema, counts and grouped status were queried; the `db` credential column was not read.
- **Domain uniqueness gap:** `store_domains` is unique on `(store_id, domain)` only, not on `domain` globally, so two stores could claim the same host. Resolution must refuse ambiguous hosts, and global uniqueness belongs in the registry contract.
- **Host → tenant mapping today:** by `tenants.front_url` / `demo_url` hostnames (and the Redis key `tenant:<host>`); no dedicated domain table on the registry side.
- **Status semantics inconsistent:** schema doc says 1 Initialized, 2 CDN, 3 DB created, 4 Demo, 5 Live DNS, 6 Live, 7 Terminated, 8 Error; `TenantStoreImportService` maps 5 and 6 → `suspended`; there is no explicit "suspended" code. → Ecommerce needs its own normalized status set plus an agreed mapping.
- **Internal APIs unauthenticated:** onboarding `routes.php` labels its `Api` prefix "unauthenticated callback endpoints" (R5 confirmed).
- **Tenant DBs are created by onboarding** (`TenantDatabaseService`, currently `<slug>_db`, `GRANT ALL`). The new `tnt_<websitename>` rule (and R1 user split) must therefore be implemented in the onboarding app; the ecommerce app should **never derive a DB name from the request host at runtime**, only read it from the trusted registry.
- MySQL limits relevant to naming: database name ≤ 64 chars; **user name ≤ 32 chars**; allowed `[a-z0-9_]`.

## Naming-rule analysis for `tnt_<websitename>`
- websitename = registrable label without the public suffix: `www.mystore.com` → `mystore`; `mystore.co.in` → `mystore` (needs the Public Suffix List, not just "drop last label"); `my-store.com` → `my_store`; punycode/IDN → `[a-z0-9_]` only.
- **Collisions are real:** `mystore.com` and `mystore.in` both → `tnt_mystore`; `my-store.com` and `my_store.com`-like variants too. Needs a policy (question to user).
- Name is fixed when the DB is created and stored in the registry; later domain changes (subdomain → custom domain) must not rename the DB.

## User decisions (2026-12-02)
| ID | Question | Decision |
|---|---|---|
| P2-D1 | `tnt_<websitename>` collision | **Numeric suffix**: `tnt_mystore`, `tnt_mystore_2`, … Fixed at creation, stored in registry, never renamed. |
| P2-D2 | Registry access | **Signed push + local copy**: Onboarding pushes HMAC-signed tenant updates; ecommerce keeps an encrypted copy in its core DB (resilient to Onboarding outages). |
| P2-D3 | Onboarding app changes | **Ecommerce side only** in Phase 02 (+ written contract + dev command to create test tenants). Onboarding changes = separate task for user approval. |
| P2-D4 | Suspended tenant | **Block all**: storefront + admin → 503 "temporarily unavailable" page; API → `TENANT_SUSPENDED`. |

## Plan written
- `PHASE_02_PLAN.md`: sequence diagrams; core tables `tenants` + `tenant_domains` (host globally unique, credentials sodium-encrypted); registry interface + DB + cache; host normalizer; `TenantResolutionMiddleware` replacing `HostHeaderMiddleware`; lazy `TenantConnectionManager` verifying `SELECT DATABASE()`; `TenantScope` for workers; HMAC-signed `PUT /api/internal/v1/tenants/{uuid}`; `TenantDatabaseNamer` (PSL) as reference implementation; dev-only provisioning + tenant migrate commands; status policy; outage behaviour (60 s TTL, 30 s negative, 10 min stale-if-error, then fail closed); tests mapped to every acceptance criterion; new dependency `jeremykendall/php-domain-parser`.
- Tracker: Phase 02 → Planning. **Awaiting user approval. No code written.**

## Approval (2026-12-03)
- User approved the plan as a whole.
- Dependencies: approved "as needed", **each with its purpose documented** (see `PHASE_02_IMPLEMENTATION_LOG.md` → Dependencies and `docs/DEPENDENCIES.md`).
- §12 defaults approved (60 s / 30 s / 10 min, ±300 s, `_app`/`_mig`, terminated → 404, Retry-After 300).
- **P2-D3 revised:** user asked to keep the Onboarding app updated too ("if possible"). It lives in `../onboardai-cake` (vhost `enrollnow.local`), which is **not a git repository**. Approach: finish the ecommerce side first, then implement the contract in Onboarding as a separate, clearly logged step; every Onboarding file is backed up before it is changed, and changes are listed file-by-file so they can be reverted.
- Status: Plan approved → In progress.
