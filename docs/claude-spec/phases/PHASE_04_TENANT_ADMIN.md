# Phase 04 — Tenant Administration and Store Configuration

**Project:** Multi-Tenant Ecommerce SaaS Platform  
**Phase:** 04 of 25  
**Status:** Updated — planned, not implemented  
**Primary stack:** CakePHP 5.x, React.js, Bootstrap, MySQL/MariaDB

## 1. Claude Code operating instructions

Read `MASTER_REQUIREMENTS.md` and `README_CLAUDE_CODE.md` before implementing this phase. Inspect the current repository and completed phases. Reuse existing working code and conventions.

Implement only this phase. Do not start later phases. Before coding, produce an implementation plan covering existing components, schema, APIs, permissions, frontend screens, tests, risks and decisions requiring approval. Wait for approval before substantial changes.

## 2. Objective

Provide the authenticated tenant with a tenant-isolated administration shell and a centralized **Site Settings** area for storefront-specific configuration and integrations.

These settings belong to the individual tenant's Ecommerce Application database/configuration scope. They must not be confused with SaaS platform settings or shared platform credentials.

## 3. Dependencies

- Phase 01 — Ecommerce Foundation.
- Phase 02 — Tenant Resolution and database connection manager.
- Phase 03 — Authentication and Authorization.

The tenant context must be established before reading or changing site settings.

## 4. Tenant administration

Implement:

- Store admin dashboard shell and permission-aware navigation.
- Store profile: business name, contact details, business addresses and support contact.
- Storefront operational settings and status.
- Store locale, time zone and default currency.
- Store contact/support details.
- Tenant-specific settings service and API.
- Configuration change audit history.
- Site Settings screen grouped by integration/category.

Do not implement SaaS registration, subscription management or tenant provisioning here.

## 5. Site Settings — integration configuration

Create a centralized Site Settings module that allows authorized tenant administrators to configure integrations used by their own storefront.

Initial settings categories:

### 5.1 AWS S3 / Media Storage

Support configuration of:

- Storage provider (initially AWS S3).
- AWS region.
- S3 bucket name or approved bucket reference.
- Tenant's unique storage prefix/folder.
- Access method / credential reference.
- Optional CloudFront distribution/domain configuration.
- Public/private object delivery policy.
- Upload size and allowed media type settings, where appropriate.

**Tenant storage isolation requirement**

Use a unique, stable, non-guessable tenant folder/prefix inside the approved bucket. Example:

```text
s3://platform-store-assets/
    tenants/
        {tenant_uuid}/
            products/
            product-variants/
            categories/
            brands/
            cms/
            themes/
            uploads/
```

The tenant prefix must be derived from the trusted tenant context or trusted tenant registry. Never accept an arbitrary tenant prefix from a browser request.

A platform may use one approved bucket with a unique prefix per tenant, or assign separate buckets through controlled infrastructure configuration. The implementation must support the chosen deployment model without allowing tenants to access another tenant's objects.

### 5.2 SMTP / Email Settings

Support tenant-specific configuration for:

- SMTP host.
- SMTP port.
- Encryption mode (TLS/STARTTLS/SSL as supported).
- Authentication username.
- Authentication secret/password.
- From name.
- From email address.
- Reply-to address.
- Test email recipient / connection test.
- Configuration status.

Do not expose the SMTP password/secret after saving. Provide a masked configured/not-configured state and a controlled replace-secret workflow.

### 5.3 Google Maps

Support:

- Google Maps API key or secure key reference.
- Enabled/disabled status.
- Intended usage configuration, such as storefront map display or address-related features.
- Configuration validation/test where an appropriate safe test is available.

If a key is intended to be used in browser code, document that it is a public browser key and must be restricted by HTTP referrer and API restrictions in Google Cloud. Do not expose server-side Google API secrets.

### 5.4 Google Analytics

Support:

- Google Analytics measurement/property identifier, such as a GA4 Measurement ID where applicable.
- Enabled/disabled status.
- Consent/analytics activation behaviour.
- Optional tag-manager identifier if separately approved.

A public measurement identifier is not equivalent to a secret credential. Do not request or store a Google account password or private OAuth credential as a simple analytics key.

Analytics scripts must respect the tenant's consent/privacy configuration and must not be injected into admin pages unless explicitly required.

### 5.5 Future integration settings

Design the settings architecture so future tenant integrations can be added without redesigning the entire settings module, for example:

- Payment provider configuration.
- Tax provider configuration.
- Shipping carrier credentials.
- CRM/ERP integration.
- Marketing/email service.
- Other storefront APIs.

Do not implement the full business integration workflows in this phase. This phase provides the secure settings/configuration foundation; each integration is implemented in its own functional phase.

## 6. Secret and credential security — mandatory

Do not store API secrets, AWS secret access keys, SMTP passwords or private tokens as ordinary plaintext values in a general settings table.

Use the following priority:

1. Prefer workload identity / IAM roles or another short-lived identity mechanism for AWS access when supported by the deployment.
2. Otherwise use a managed secrets store or an approved encrypted credential store.
3. Store only a secret reference or encrypted value in the tenant database, with encryption keys kept outside the database.
4. Never send secret values back to React after saving.
5. Never include secrets in logs, exception messages, audit diffs, exports or API responses.
6. Restrict who can view/update integration configuration.
7. Audit secret replacement and integration configuration changes without recording the secret itself.
8. Support separate development, staging and production credentials.
9. Provide a safe test/connection status without disclosing credentials.

For AWS S3, prefer a tenant-scoped role/policy or a server-side storage service that restricts writes to the tenant's assigned prefix. Do not give tenant users broad bucket administration permissions.

If a shared AWS role is used, the backend must enforce the tenant prefix and object access policy. Do not rely on a folder name alone as the security boundary.

## 7. Suggested data model

Inspect the existing schema before creating tables. Adapt names and relationships to project conventions.

### `site_settings`

Suggested fields:

- id
- setting_group
- setting_key
- setting_value (only for non-secret configuration)
- value_type
- enabled
- created
- modified

Use a unique constraint appropriate to the tenant database, such as `(setting_group, setting_key)`.

### `integration_configurations`

Suggested fields:

- id
- integration_code
- display_name
- enabled
- environment
- configuration_status
- non_secret_configuration (structured validated configuration where appropriate)
- secret_reference (reference only; do not store plaintext)
- last_tested_at
- last_test_status
- created
- modified

### `integration_configuration_audit_logs`

Suggested fields:

- id
- integration_configuration_id
- action
- changed_by
- safe_change_summary
- created

Do not store secret values or secret-bearing before/after snapshots in audit records.

### Storage-specific configuration

Store the approved bucket identifier, region, tenant prefix and delivery configuration as validated non-secret settings or references. Do not allow a tenant administrator to change the bucket to an arbitrary bucket or arbitrary prefix unless the platform explicitly authorizes that capability.

## 8. APIs

Follow the existing API versioning and authentication conventions. Suggested endpoints:

| Method | Endpoint | Purpose |
|---|---|---|
| GET | `/api/v1/store/settings` | Retrieve allowed store settings |
| PUT | `/api/v1/store/settings` | Update store settings |
| GET | `/api/v1/store/integrations` | List configured integrations and safe status |
| PUT | `/api/v1/store/integrations/{code}` | Create/update integration configuration |
| POST | `/api/v1/store/integrations/{code}/test` | Test a configured integration |
| DELETE | `/api/v1/store/integrations/{code}/credential` | Remove/disable stored credential reference, subject to policy |

Never return secret values. Responses may indicate `configured: true`, masked status, last test result and non-sensitive configuration.

## 9. Frontend requirements

Build a Site Settings area with sections:

- General Store Settings.
- Media Storage / AWS S3.
- Email / SMTP.
- Google Maps.
- Google Analytics.
- Other Integrations (future-ready).

Each integration screen should provide:

- Enable/disable control.
- Required non-secret fields.
- Secure secret entry/replacement field.
- Masked configured status.
- Test connection/action where supported.
- Save and validation feedback.
- Last test result and timestamp.
- Permission-aware controls.

Do not populate secret input fields with stored secret values.

## 10. Acceptance criteria

- Tenant A can only read/update Tenant A's settings.
- Tenant B cannot access Tenant A's configuration or secret references.
- Secret values are never returned to the browser.
- Secret values are not written to logs or audit records.
- AWS storage configuration identifies the approved bucket and tenant prefix.
- SMTP settings can be saved and safely tested without revealing the password.
- Google Maps and Analytics identifiers are handled according to whether they are public browser identifiers or private server credentials.
- Integration settings are extensible without changing unrelated modules.
- Existing regression tests pass.

## 11. Completion report

Report implemented screens, APIs, schema, credential storage mechanism, tenant-isolation tests, configuration test results, limitations and dependencies for Phase 05.

Update the phase tracker. Stop and wait for approval before moving to Phase 05.
