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
8. **Verify**: `GET /api/v1/health/ready` → 200; `/admin/system` shows "All services are operational".

## 2. Build artifacts

- PHP: `composer install --no-dev --optimize-autoloader` (production excludes DebugKit, dotenv, test tools).
- Frontend: `npm ci && npm run build` → `webroot/build/` (git-ignored; built in CI/deploy, never committed).

## 3. Production outline (GCP) — Planned

- Start: one Compute Engine VM (nginx/Apache + PHP-FPM 8.4) + Cloud SQL for MySQL 8.4, matching master §11 ("one server initially, but separable").
- Keep web, queue workers and scheduled jobs as separate processes/services so they can be split later.
- Secrets: GCP Secret Manager → environment variables. No `.env` file in production.
- Required env: `APP_ENV=production`, `DEBUG=false`, `SECURITY_SALT` (≥32 chars), `APP_FULL_BASE_URL=https://…`, `DB_*`, `LOG_DRIVER=stdout` (Cloud Logging).
- Load balancer health checks: liveness `/api/v1/health/live`, readiness `/api/v1/health/ready`.
- HTTPS at the load balancer; HSTS planned.
- Deploy steps: build artifacts → maintenance-safe `composer migrate` with the migrator account → switch release → smoke test health → monitor logs by `request_id`.

## 4. Backups and restore — Planned

Cloud SQL automated backups + point-in-time recovery; per-tenant DB export/restore procedure to be written with Phase 02 (tenant DBs). A restore must be tested before go-live.

## 5. Rollback

- Code: redeploy the previous release.
- Schema: `composer migrate:rollback` only for reversible migrations and only after checking for data loss; prefer forward fixes in production.
