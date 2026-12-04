# Ecommerce Application (multi-tenant SaaS)

Storefronts, store administration and tenant commerce for the multi-tenant ecommerce platform.
CakePHP 5.4 backend, React 19 + TypeScript + Bootstrap 5.3 frontend, MySQL 8.4, one database per tenant.

- Product spec: [docs/claude-spec/MASTER_REQUIREMENTS.md](docs/claude-spec/MASTER_REQUIREMENTS.md)
- Phase briefs: [docs/claude-spec/phases/](docs/claude-spec/phases/)
- Progress: [docs/IMPLEMENTATION/PHASE_TRACKER.md](docs/IMPLEMENTATION/PHASE_TRACKER.md)
- Architecture: [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) · API: [docs/API_STANDARDS.md](docs/API_STANDARDS.md) · Security: [docs/SECURITY.md](docs/SECURITY.md)
- Tenancy: [docs/TENANT_ARCHITECTURE.md](docs/TENANT_ARCHITECTURE.md) · Sign-in & permissions: [docs/AUTH_ARCHITECTURE.md](docs/AUTH_ARCHITECTURE.md) · Store settings: [docs/STORE_SETTINGS.md](docs/STORE_SETTINGS.md) · Storefront & design: [docs/STOREFRONT.md](docs/STOREFRONT.md), [docs/STOREFRONT_DESIGN.md](docs/STOREFRONT_DESIGN.md) · Onboarding contract: [docs/REGISTRY_CONTRACT.md](docs/REGISTRY_CONTRACT.md) · Dependencies: [docs/DEPENDENCIES.md](docs/DEPENDENCIES.md)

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
# 4. local stores (dev only; needs the provisioner account, see DEPLOYMENT.md)
bin/cake tenant provision-dev alpha.shopify.local --display-name "Alpha Store"
bin/cake tenant migrate --all
# 4b. the store's first admin (Super Admin / Owner): emails a set-password link,
#     which lands in tmp/mail/*.eml in development (MAIL_TRANSPORT=file)
bin/cake user invite-owner --tenant <uuid from "bin/cake tenant list"> --email you@example.com --name "Your Name"
# 5. run
bin/cake server -p 8765
curl -H "Host: alpha.shopify.local" http://localhost:8765/api/v1/tenant
curl -H "Host: alpha.shopify.local" http://localhost:8765/          # storefront (Phase 05)
```

The store is chosen **only** from the request host. `/admin` exists on store hosts (e.g. http://alpha.shopify.local/admin), not on the platform host.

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

## Phase 06 at a glance

Online store → Pages (page builder with 26 widgets, versions, scheduling), Menus (main menu with product categories at any depth, footer menu), Media (store image library), Forms (messages, newsletter subscribers). See [docs/CMS.md](docs/CMS.md).
