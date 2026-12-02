# Ecommerce Application (multi-tenant SaaS)

Storefronts, store administration and tenant commerce for the multi-tenant ecommerce platform.
CakePHP 5.4 backend, React 19 + TypeScript + Bootstrap 5.3 frontend, MySQL 8.4, one database per tenant.

- Product spec: [docs/claude-spec/MASTER_REQUIREMENTS.md](docs/claude-spec/MASTER_REQUIREMENTS.md)
- Phase briefs: [docs/claude-spec/phases/](docs/claude-spec/phases/)
- Progress: [docs/IMPLEMENTATION/PHASE_TRACKER.md](docs/IMPLEMENTATION/PHASE_TRACKER.md)
- Architecture: [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) · API: [docs/API_STANDARDS.md](docs/API_STANDARDS.md) · Security: [docs/SECURITY.md](docs/SECURITY.md)

## Quick start (local)

Full instructions: [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md).

```bash
# 1. databases + least-privilege users (once; see the comment at the top of the script)
#    scripts/sql/phase01_create_core_databases.sql
# 2. config
cp config/.env.example config/.env      # fill DB passwords and SECURITY_SALT
# 3. dependencies, schema, frontend
composer install
composer migrate
cd frontend && npm ci && npm run build && cd ..
# 4. run
bin/cake server -p 8765                 # http://localhost:8765/admin
```

## Checks

```bash
composer check                          # PHPCS + PHPStan L8 + PHPUnit
cd frontend && npm run lint && npm run typecheck && npm test && npm run build
bash scripts/ci/check-no-secrets.sh
```

## Rules of the road

- Implement one approved phase at a time; update the tracker and phase record.
- Never commit `config/.env`, `config/app_local.php` or any credential.
- Never trust tenant ids, prices or totals from the browser.
