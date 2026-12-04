# Deployment

Status: **local development: Implemented.** GCP production: **Planned** (documented outline only; nothing is provisioned).

## 1. Local development (Windows, Apache 2.4 + PHP 8.4 + MySQL 8.4)

1. **Database** (once). In the `mysql` client as an admin user:
   ```sql
   SET @app_pw = '<strong password>';
   SET @mig_pw = '<different strong password>';
   SOURCE D:/Installations/Apache24/htdocs/shopify/scripts/sql/phase01_create_core_databases.sql;
   ```
2. **Environment**: copy `config/.env.example` → `config/.env` and fill `DB_PASSWORD` (= @app_pw), `DB_MIGRATOR_PASSWORD` and `DB_TEST_PASSWORD` (= @mig_pw). Generate `SECURITY_SALT` with `php -r "echo bin2hex(random_bytes(32));"`.
3. **Dependencies**: `composer install`; `cd frontend && npm ci`.
4. **Migrations**: `composer migrate` (then `composer migrate:status`).
5. **Frontend build**: `cd frontend && npm run build` (writes `webroot/build/`).
6. **Web server**, choose one:
   - Built-in: `bin/cake server -p 8765` → http://localhost:8765
   - Apache: append `deploy/apache/shopify.local.conf` to `conf/extra/httpd-vhosts.conf`, add `127.0.0.1 shopify.local` to the Windows hosts file, and restart Apache with `-D php8`. → http://shopify.local
7. **Frontend hot reload** (optional): set `VITE_DEV_SERVER_URL=http://localhost:5173` in `config/.env`, run `npm run dev` in `frontend/`, and open `/admin` through PHP.
8. **Tenancy (Phase 02)**:
   - In `config/.env`: `TENANCY_PLATFORM_HOSTS`, `TENANCY_PLATFORM_BASE_DOMAIN`, `TENANT_CREDENTIALS_KEY` (`php -r "echo base64_encode(random_bytes(32));"`), `REGISTRY_PUSH_KEYS`, `TENANT_PROVISIONER_*` (see `.env.example`).
   - Phase 03: `APP_URL_SCHEME=http` (local links in emails), `MAIL_TRANSPORT=file` (emails become `.eml` files in `tmp/mail/`: open the newest one to follow an invitation or password-reset link), `MAIL_FROM_*`.
   - Phase 04: `TENANT_SETTINGS_KEY` (`php -r "echo base64_encode(random_bytes(32));"`; encrypts store integration secrets, including each store's AWS keys since Phase 05 Addendum A). After pulling: `bin/cake tenant migrate --all`.
   - Phase 05 Addendum A: media storage is configured **per store in the admin** (its own S3 bucket and keys). The former `STORAGE_S3_BUCKET`, `STORAGE_S3_REGION`, `STORAGE_CDN_URL`, `AWS_ACCESS_KEY_ID` and `AWS_SECRET_ACCESS_KEY` server settings are no longer read; remove them from `config/.env`.
   - Phase 05: after pulling, run `bin/cake tenant migrate --all` (design tables) and `cd frontend && npm ci && npm run build`. The build now also produces the storefront CSS per layout and the storefront script. No new environment variables.
   - After pulling Phase 03: `bin/cake tenant migrate --all` (creates the auth tables and roles in every store), then give an existing store its owner: `bin/cake user invite-owner --tenant <uuid> --email <email> --name "<name>"` (or the Onboarding "Store admins" tab).
   - Once, as MySQL admin: `SET @prov_pw='<TENANT_PROVISIONER_PASSWORD>'; SOURCE …/scripts/sql/phase02_create_tenant_provisioner.sql;`
   - Create stores: `bin/cake tenant provision-dev alpha.shopify.local --display-name "Alpha Store"` (and `beta…`), then `bin/cake tenant migrate --all`, `bin/cake tenant list`.
   - Apache: the vhost has `ServerAlias *.shopify.local`. Windows hosts has no wildcards: add `127.0.0.1 alpha.shopify.local` and `127.0.0.1 beta.shopify.local` (admin), then restart Apache.
   - Without hosts entries you can test with the built-in server: `curl -H "Host: alpha.shopify.local" http://localhost:8765/api/v1/tenant`.
9. **Verify**: `GET /api/v1/health/ready` → 200; `http://alpha.shopify.local/admin/system` shows the Alpha store and "All services are operational"; `http://shopify.local/admin` → 404 (platform host has no store).

## 2. Build artifacts

- PHP: `composer install --no-dev --optimize-autoloader` (production excludes DebugKit, dotenv, test tools).
- Frontend: `npm ci && npm run build` → `webroot/build/` (git-ignored; built in CI/deploy, never committed).

## 3. Production outline (GCP) — Planned

- Start: one Compute Engine VM (nginx/Apache + PHP-FPM 8.4) + Cloud SQL for MySQL 8.4, matching master §11 ("one server initially, but separable").
- Keep web, queue workers and scheduled jobs as separate processes/services so they can be split later.
- Secrets: GCP Secret Manager → environment variables. No `.env` file in production.
- Required env: `APP_ENV=production`, `DEBUG=false`, `SECURITY_SALT` (≥32 chars), `APP_FULL_BASE_URL=https://…`, `DB_*`, `LOG_DRIVER=stdout` (Cloud Logging), `TENANCY_PLATFORM_HOSTS`, `TENANCY_PLATFORM_BASE_DOMAIN`, `TENANT_CREDENTIALS_KEY`, `REGISTRY_PUSH_KEYS`, and since Phase 03 `APP_URL_SCHEME=https`, `MAIL_TRANSPORT=smtp` + `SMTP_HOST`/`SMTP_PORT`/`SMTP_USERNAME`/`SMTP_PASSWORD`/`SMTP_TLS`, `MAIL_FROM_ADDRESS`/`MAIL_FROM_NAME`. **Never** `TENANT_PROVISIONER_*` (dev/test only) and never `MAIL_TRANSPORT=file` (it writes live single-use links to disk).
- Cron (Phase 03): `bin/cake tenant sessions-gc --all` hourly (expired staff/customer sessions).
- Phase 05: the deployment must include `storefront/` (layouts and themes are platform code) and the built `webroot/build/`. Adding a layout or theme means deploying its files and rebuilding. The storefront is served at `/` on store hosts.
- Phase 04: `TENANT_SETTINGS_KEY` (secrets manager, with backup; losing it makes stored store secrets unreadable, including every store's AWS keys).
- Phase 05 Addendum A: no server-wide bucket. Each store enters its own S3 bucket, region, folder, CDN and an IAM user's keys (recommended policy: `s3:PutObject/GetObject/DeleteObject` on `arn:aws:s3:::<bucket>/<folder>/*`). The server needs outbound HTTPS to Amazon S3.
- Before running more than one web server: move the `tenant_registry` and `rate_limit` caches to Redis (`CACHE_TENANT_REGISTRY_URL`, `CACHE_RATE_LIMIT_URL`), otherwise login limits and lockout counters are per server.
- Load balancer must pass the original `Host` header; health checks must use a platform host.
- More than one web server → move cache `tenant_registry` to Redis (`CACHE_TENANT_REGISTRY_URL`) so pushes invalidate everywhere.
- Load balancer health checks: liveness `/api/v1/health/live`, readiness `/api/v1/health/ready`.
- HTTPS at the load balancer; HSTS planned.
- Deploy steps: build artifacts → maintenance-safe `composer migrate` with the migrator account → switch release → smoke test health → monitor logs by `request_id`.

## 4. Backups and restore — Planned

Cloud SQL automated backups + point-in-time recovery. Per-tenant: `mysqldump --single-transaction tnt_<name>` export / import into the same name, then `bin/cake tenant migrate --tenant <uuid>`. Back up `TENANT_CREDENTIALS_KEY` separately (without it the core DB's tenant credentials are unusable). A restore must be tested before go-live.

## 5. Rollback

- Code: redeploy the previous release.
- Schema: `composer migrate:rollback` only for reversible migrations and only after checking for data loss; prefer forward fixes in production.

## 6. Phase 06 notes

- After deploying: `bin/cake tenant migrate --all` (five tenant migrations: pages, menus, redirects, media library, form submissions).
- Writable cache folders: `tmp/htmlpurifier/` (HTMLPurifier definitions; created automatically) and `tmp/cache/storefront/` (rendered menus, `storefront_menus` cache, 10 minutes). With more than one web server, move `storefront_menus` to Redis like the other caches (`CACHE_STOREFRONT_MENUS_URL`).
- Contact-form emails use the store's SMTP when it is active, otherwise the platform transport (`MAIL_TRANSPORT`).
