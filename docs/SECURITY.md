# Security

Status legend: **Implemented** · **Planned (phase)**.

## 1. Secrets and configuration — Implemented

- All secrets come from environment variables. Locally: `config/.env` (git-ignored; template `config/.env.example`). Production: real environment variables or a secrets manager (GCP Secret Manager planned).
- `config/.env` is loaded only if the dev-only `josegonzalez/dotenv` package is installed, so a production `composer install --no-dev` can't read it.
- `config/app.php` and `app_local.php` contain no credentials.
- `EnvironmentGuard` refuses to boot when `APP_ENV` isn't development/test (unknown values count as production) and any of these hold: DEBUG on, salt shorter than 32 characters or a placeholder, or `APP_FULL_BASE_URL` not https. The salt argument is `#[SensitiveParameter]` so it never appears in stack traces.
- `scripts/ci/check-no-secrets.sh` (CI + local) fails on tracked `.env`/`app_local.php`/key files and on hard-coded secret-looking assignments. Verified to catch a planted secret.

## 2. Database access — Implemented (core)

- Runtime user `ecom_app` has DML only; schema changes use `ecom_migrator`. CI asserts the runtime user cannot run DDL.
- Root/admin credentials are never used by the app.
- 3-second connect timeout so a dead DB can't hang workers.
- **Tenant databases (Phase 02):** one DML-only runtime account per tenant; DDL account used only by `tenant migrate`; grants verified by tests (runtime account denied on another tenant's DB and denied DDL). Tenant passwords are encrypted at rest with libsodium secretbox (`TENANT_CREDENTIALS_KEY`, key-id prefix for rotation), decrypted only in memory at first use, never logged, never in responses or debug dumps (`__debugInfo` redacts; `#[SensitiveParameter]`).
- The connection is verified (`SELECT DATABASE()` must equal the registry name) before use.
- **Losing `TENANT_CREDENTIALS_KEY` makes every stored tenant password unreadable.** Keep it in the secrets manager with backups; rotate by adding a new key id.

## 3. HTTP — Implemented

- Host header validated on **every** request by `TenantResolutionMiddleware`: only platform hosts and active registry domains are served; invalid hosts → 400, unknown → 404. `X-Forwarded-Host` and tenant headers/params are ignored (`trustProxy` off).
- CSRF (`CsrfProtectionMiddleware`) on the web scope: HttpOnly, SameSite=Lax, Secure outside dev/test. API scope is excluded because it will use token auth (Phase 03); a cookie-authenticated API would need CSRF re-evaluated.
- No catch-all routes (`fallbacks()` removed): only explicitly routed actions are reachable.
- Admin shell: `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `noindex`.
- API responses: `Cache-Control: no-store`, `nosniff`.
- HTTPS is required in production (enforced at the load balancer/web server; `APP_FULL_BASE_URL` must be https).
- Planned (03/25): Content-Security-Policy, HSTS, rate limiting, auth, session hardening.

## 4. Error handling and information leakage — Implemented

- 5xx API errors return a generic message. Internal 4xx messages (e.g. route-not-found text) are replaced with generic ones.
- Debug details (exception class, message, file, line) only when DEBUG is on. Tests assert both modes.
- Health endpoints return only check names, status and duration: no hosts, DB names, users or error text (tested).

## 5. Logging — Implemented

- JSON lines with `request_id`. Context keys containing password, secret, token, authorization, cookie, api_key, private_key, salt, card_number, cvv, cvc or ssn are replaced with `[REDACTED]` at any depth (tested).
- Message text isn't scanned: **never interpolate secrets or personal data into log messages.**
- Incoming `X-Request-Id` values are accepted only if they match `[A-Za-z0-9._-]{8,64}`, which prevents log forging.
- Query logging is off by default; enable only locally (queries can contain personal data).

## 6. Frontend — Implemented

- No secrets, tenant ids or DB details in the bundle; the API client sends same-origin credentials only.
- Hiding UI isn't authorization; the backend enforces access (Phase 03).

## 7. Dependency hygiene

- Composer: `composer audit` ran during install, no advisories. npm: `npm audit --omit=dev` 0 vulnerabilities.
- Dependabot: composer, npm, GitHub Actions (weekly).
- npm install scripts require explicit approval (npm 11). `@parcel/watcher` is intentionally not approved.

## 8. Internal APIs — Implemented (Phase 02)

- Onboarding → ecommerce registry push: HMAC-SHA256 over method, path, timestamp, nonce and body hash; ±300 s window; single-use nonces (stored after verification); key rotation via `REGISTRY_PUSH_KEYS`; same 401 for every failure; reachable only on platform hosts. See [REGISTRY_CONTRACT.md](REGISTRY_CONTRACT.md).

## 9. Not yet covered (tracked)

Authentication, authorization, rate limiting, CSP/HSTS, upload validation, webhook signatures, audit log: phases 03, 06, 15, 24, 25. Tenant isolation tests: implemented in Phase 02 and mandatory for every later phase touching tenant data.
