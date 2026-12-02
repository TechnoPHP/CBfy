# Multi-Tenant Ecommerce SaaS Platform — Master Requirements

**Purpose:** Master product, architecture and delivery reference for Claude Code.  
**Application:** Ecommerce Application (separate from SaaS Onboarding Application)  
**Backend:** CakePHP 5.x · **Frontend:** React.js · **UI:** Bootstrap · **Database:** MySQL/MariaDB  
**Initial market:** United States · **Initial hosting:** Google Cloud Platform  
**Architecture:** Multi-tenant, one ecommerce database per tenant  
**Delivery:** Phase-by-phase; do not implement all modules in one pass.

## 1. How this document is used

This is the authoritative product-level specification. It defines the product boundaries, architecture, business capabilities, cross-module rules and delivery sequence. Each `phases/PHASE_XX_*.md` file is the implementation brief for one phase.

Read `README_CLAUDE_CODE.md` first. Claude Code must inspect the actual repository before proposing or changing code. Existing code and conventions must be respected; do not assume the repository is empty.

## 2. Product vision

Build a complete, extensible, multi-tenant ecommerce platform that lets independent businesses operate their own storefronts and administration areas. It must support B2C and B2B commerce, configurable storefronts, products, flexible pricing, discounts, promotions, tax, checkout, orders, payments, inventory, procurement, fulfilment, returns, POS, analytics and integrations.

The platform is not a single-store website. It is a SaaS product serving multiple independent tenant businesses.

## 3. Application boundary

There are two separate applications:

### A. SaaS Onboarding and Platform Management Application
Responsible for registration, business verification, subscriptions, plans, tenant provisioning, tenant database creation, domain registry, tenant status and platform administration. It has its own central SaaS database.

### B. Ecommerce Application
The application specified here. It provides public storefronts, store administration and all tenant commerce operations. It must not duplicate onboarding, subscription or platform tenant-provisioning responsibilities.

The Ecommerce Application may communicate with the SaaS application through authenticated, versioned server-to-server APIs. It must not depend on the SaaS administration frontend being available for normal storefront operations.

## 4. Multi-tenant architecture — mandatory

- Each tenant has a separate ecommerce database, for example `ecommerce_tenant_0001`.
- Tenant products, customers, dealers, pricing, tax settings, orders, payments references, inventory, CMS, themes and other business records belong in that tenant's database.
- Do not create shared tenant business tables containing records for multiple tenants.
- Resolve the tenant from a validated hostname/domain using a trusted registry or secure internal service.
- Never trust a tenant ID, database name, connection string or tenant header supplied by the browser.
- Use tenant-specific restricted database credentials. Never use a database administrator credential for normal runtime access.
- Keep credentials out of React, browser bundles, logs and API responses.
- Ensure request-scoped tenant context and database connections cannot leak between requests, workers or tenants.
- Background jobs must carry a trusted tenant reference and re-establish tenant context safely.
- Reject unknown, suspended or otherwise disallowed tenants according to documented status policy.
- Custom domains and platform subdomains must both be supported by the domain-resolution design.

## 5. Technology and engineering standards

- Backend: CakePHP 5.x and supported PHP version discovered in the repository.
- Frontend: React.js and Bootstrap, respecting the current build tooling.
- Database: MySQL/MariaDB, with CakePHP migrations.
- API: versioned REST APIs unless the existing project has an approved alternative.
- Use thin controllers and domain/application services for business logic.
- Use CakePHP ORM, validation, authorization and middleware appropriately.
- Use reusable React components and module-level frontend organization.
- Validate all input server-side. Frontend validation is for usability, not security.
- Use transactions for multi-step financial, inventory and order operations.
- Use idempotency for payment, webhook, order submission and retryable operations.
- Add indexes, unique constraints and foreign keys based on actual query and integrity needs.
- Use secure secrets management and environment-specific configuration.
- Do not store raw card numbers or CVV.
- Do not execute tenant-supplied PHP or arbitrary JavaScript.
- Write unit, integration, API, authorization and tenant-isolation tests.
- Keep code, migrations, tests and documentation in version control.

## 6. User types and access

Store-side roles may include Store Owner, Store Administrator, Store Manager, Catalog Manager, Marketing Manager, Sales Manager, Finance Manager, Warehouse Manager, Procurement Manager, Customer Support Agent, Dealer Manager, Content Manager and Fulfilment Manager.

Dealer companies may have multiple users, such as Dealer Owner, Dealer Administrator, Purchasing Manager, Buyer and Accounts User.

Customers may be guests, registered consumers, business customers or wholesale customers.

Implement backend-enforced role-based access control with granular permissions. Hiding a button in React is not authorization. Company/dealer users must only access their own company's permitted records.

## 7. Functional modules

1. Storefront management.
2. Theme management.
3. CMS and visual page builder.
4. Product and catalog management.
5. Flexible pricing management.
6. Discount management.
7. Promotion and campaign management.
8. Customer management.
9. B2B dealer and company management.
10. Tax management and calculation engine.
11. Cart and checkout.
12. Order management system (OMS).
13. Payment management.
14. Inventory and warehouse management.
15. Procurement and supplier management.
16. Shipping, fulfilment and logistics.
17. Returns, refunds and warranty.
18. Marketing and SEO.
19. POS.
20. Analytics and reporting.
21. Notifications and communications.
22. Workflow automation.
23. APIs and third-party integrations.
24. Security, administration and operational controls (cross-cutting).
25. Advanced enterprise and international commerce capabilities.

The phase files define the planned implementation sequence and scope.

## 8. Important business rules

### 8.1 Financial source of truth
The backend is authoritative for prices, eligibility, discounts, promotions, shipping, tax and payable amounts. Never trust browser-submitted totals.

### 8.2 Pricing, discounts and promotions
Pricing determines the applicable commercial price. A discount defines a financial benefit. A promotion coordinates campaign eligibility, timing and presentation. Keep these concepts separate but integrated.

Discount stacking, priority, exclusions and combination rules must be explicit and testable. Consumer promotions must not automatically apply to dealer orders unless configured.

### 8.3 Tax
Support tenant-maintained tax rules and independent tax calculation providers through a provider abstraction. Initial US tax design must account for seller tax obligations/nexus, registrations, destination/origin sourcing as applicable, product taxability, exemptions, shipping taxability and relevant jurisdictions.

Calculation modes:
- `manual_rules`
- `provider_only`
- `manual_with_provider_fallback`
- `provider_with_manual_backup`

Recommended default architecture mode: `manual_with_provider_fallback`, but do not activate incomplete or unvalidated manual rules.

Tax calculation hierarchy:
1. Use tenant-configured rules only when complete, validated and applicable.
2. If local rules are incomplete or cannot reliably calculate the transaction, use the configured provider.
3. If no reliable calculation is available, follow an explicit tenant policy such as block checkout, manual review or an approved validated backup.

Do not implement simplistic geographic fallback such as missing city tax = state tax, missing state tax = country tax, or missing country tax = zero. Jurisdiction components must be resolved as applicable components, not treated as mutually exclusive fallback levels. Distinguish valid zero tax, non-taxable transaction, no collection obligation, missing configuration and provider failure.

Potential providers include TaxJar, Avalara and Stripe Tax. Confirm current provider capabilities, eligibility, commercial terms and API behaviour before integration. Provider adapters must normalize responses without pretending every provider supports identical features.

Tax calculation, reporting, filing and remittance are separate capabilities. Preserve tax calculation snapshots and provider references on orders.

### 8.4 Orders and snapshots
A confirmed order must preserve the financial facts used at confirmation: product/variant, quantity, unit price, pricing rule, discount, promotion, shipping, tax breakdown, currency, totals and relevant external references. Historical orders must not change when current catalog, discount or tax settings change.

### 8.5 Inventory
Inventory mutations must be transactional and auditable. Define reservation, release, allocation and concurrency behaviour. Do not allow simultaneous checkouts to oversell stock unless an explicit backorder/preorder policy permits it.

### 8.6 CMS and themes
Store layouts as validated structured configuration, not arbitrary executable code. Keep draft and published versions separate. Public storefronts render only published content. Theme code is platform-managed; tenant customization is configuration/data.

### 8.7 Integrations
Use adapters/interfaces for payment, tax, shipping, accounting, ERP, CRM and other external services. Implement secure credentials, webhook verification, idempotency, retries, rate limits and observable error handling.

## 9. Storefront and SEO requirements

Storefronts must be responsive, accessible and performant. Important product, category and CMS content must be discoverable by search engines; do not rely exclusively on client-only rendering for SEO-critical pages. Provide configurable metadata, canonical URLs, sitemap, robots rules, structured data and redirects. Use CDN-compatible assets and secure media delivery.

## 10. Data and security requirements

- Tenant isolation applies to APIs, database queries, caches, files, exports, search indexes, jobs and logs.
- Enforce authorization server-side.
- Use secure password hashing and session/token practices.
- Prevent SQL injection, XSS, CSRF where applicable, insecure direct object references and mass assignment.
- Validate file type, size and storage permissions; prevent executable uploads.
- Protect secrets and sensitive customer data.
- Verify webhook signatures and make webhook processing idempotent.
- Rate-limit sensitive endpoints.
- Audit privileged and financially significant actions.
- Avoid logging payment secrets, credentials or unnecessary personal data.
- Use HTTPS in production.

## 11. Operational and scalability requirements

The initial deployment may use one GCP server, but avoid architecture that assumes one server forever. Keep web requests, queues and scheduled/background work separable. Add structured logs, health checks, metrics hooks, caching, pagination, database indexes and query optimization. Document backup, restore, migration and deployment processes.

## 12. Delivery roadmap

| Phase | Scope |
|---|---|
| 01 | Ecommerce foundation and repository architecture |
| 02 | Tenant resolution and tenant database connection manager |
| 03 | Authentication and authorization |
| 04 | Tenant administration and store configuration |
| 05 | Theme management |
| 06 | CMS and visual page builder |
| 07 | Product and catalog |
| 08 | Pricing engine |
| 09 | Discount engine |
| 10 | Customer and B2B management |
| 11 | Tax management and calculation |
| 12 | Promotion and campaign management |
| 13 | Cart and checkout |
| 14 | Order management |
| 15 | Payment integration |
| 16 | Inventory and warehouse |
| 17 | Procurement |
| 18 | Shipping and logistics |
| 19 | Returns, refunds and warranty |
| 20 | Marketing and SEO |
| 21 | POS |
| 22 | Analytics and reporting |
| 23 | Notifications and automation |
| 24 | External integrations |
| 25 | Advanced enterprise capabilities and hardening |

The sequence may be changed only after documenting dependencies and obtaining approval. A phase must not be declared complete merely because code has been generated.

## 13. Definition of done for every phase

A phase is complete only when:
- Scope and acceptance criteria are implemented.
- Migrations apply and rollback as appropriate.
- Backend validation and authorization are implemented.
- Frontend workflows are usable and responsive.
- Unit/integration/API tests pass.
- Tenant isolation tests pass where relevant.
- Existing regression tests pass.
- No known critical security or data-integrity defect remains.
- Documentation reflects actual implementation.
- A completion report lists changed files, migrations, APIs, screens, tests, limitations and next dependencies.

## 14. Required project documentation

Maintain `/docs` with:
- `MASTER_REQUIREMENTS.md`
- `ARCHITECTURE.md`
- `TENANT_ARCHITECTURE.md`
- `DATABASE_DESIGN.md`
- `DATABASE_RELATIONSHIPS.md`
- `API_STANDARDS.md`
- `SECURITY.md`
- `DEPLOYMENT.md`
- `TESTING_STRATEGY.md`
- `IMPLEMENTATION/PHASE_TRACKER.md`
- one implementation record for each phase.

Documentation must distinguish planned, implemented, tested and deferred functionality.

## 15. Final instruction

Treat this file as the authoritative master product specification. Treat each phase file as the scoped implementation instruction for that phase. Start with Phase 01 only. Do not implement later phases prematurely. Inspect the repository, prepare the plan, explain assumptions and risks, then implement the approved phase. Maintain consistency with this architecture throughout the project.
