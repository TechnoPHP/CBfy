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
- CSRF (`CsrfProtectionMiddleware`, double submit) on the web scope **and, since Phase 03, on `/api/v1`** (the API is cookie-session authenticated): HttpOnly cookie, SameSite=Lax, Secure outside dev/test; unsafe methods need `X-CSRF-Token` (the admin page renders the token in a meta tag) → otherwise 403 `CSRF_TOKEN_MISMATCH`. The signed internal API uses no cookies and is exempt.
- No catch-all routes (`fallbacks()` removed): only explicitly routed actions are reachable.
- Admin shell: `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Cache-Control: no-store`, `noindex`.
- API responses: `Cache-Control: no-store`, `nosniff`.
- HTTPS is required in production (enforced at the load balancer/web server; `APP_FULL_BASE_URL` must be https).
- Planned (25): Content-Security-Policy, HSTS. (Authentication, sessions and rate limiting: §10.)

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
- Hiding UI isn't authorization; the backend enforces access (Phase 03: every admin route declares a permission and is checked server-side).

## 7. Dependency hygiene

- Composer: `composer audit` ran during install, no advisories. npm: `npm audit --omit=dev` 0 vulnerabilities.
- Dependabot: composer, npm, GitHub Actions (weekly).
- npm install scripts require explicit approval (npm 11). `@parcel/watcher` is intentionally not approved.

## 8. Internal APIs — Implemented (Phase 02)

- Onboarding → ecommerce registry push: HMAC-SHA256 over method, path, timestamp, nonce and body hash; ±300 s window; single-use nonces (stored after verification); key rotation via `REGISTRY_PUSH_KEYS`; same 401 for every failure; reachable only on platform hosts. See [REGISTRY_CONTRACT.md](REGISTRY_CONTRACT.md).

## 9. Not yet covered (tracked)

CSP/HSTS, MFA, upload validation, webhook signatures, API tokens: phases 06, 15, 21/24, 25. Tenant isolation tests: implemented in Phase 02 and mandatory for every later phase touching tenant data; authentication isolation tests (store A credentials, sessions and tokens useless on store B): Phase 03.

## 10. Authentication and authorization — Implemented (Phase 03)

Full design: [AUTH_ARCHITECTURE.md](AUTH_ARCHITECTURE.md). Security-relevant points:

- **Server sessions in each store's database**, one system per realm: store admins (`STAFFSESSID`, `staff_sessions`) and customers (`CUSTSESSID`, `customer_sessions`) are fully separate (decision P3-D6). Cookies HttpOnly, host-only, SameSite=Lax, Secure outside dev/test; only the SHA-256 of the session id is stored; new id on every login; idle and absolute timeouts; sessions bound to the store uuid; revoke-all on password reset, disable and role change.
- **Passwords**: argon2id, rehash on login, 12–200 characters, not containing the email name; unknown accounts verified against a dummy hash (no timing oracle); one 401 message for every login failure.
- **Abuse limits**: per-account lockout (5 failures → 15 min, doubling to 24 h), per-IP limits on login / forgot / register / token endpoints (429 + `Retry-After`), separate buckets for staff and customers. Counters in the `rate_limit` cache (**Redis before scaling out**).
- **Tokens** (invitation, reset, verification): 32 random bytes, only the SHA-256 stored, single use, short-lived, newest invalidates older ones, carried in the **URL fragment** (never in server logs or `Referer`), rejected across realms and stores.
- **Authorization**: deny by default; every admin route declares `_permission` (enforced by a test); `cakephp/authorization` request policy + "every request authorized" check; store-admin management, roles and audit log are reserved for the Super Admin (Owner) role (decision P3-D5) — the role editor refuses to grant them to the roles the Super Admin creates (only Super Admin is built in, Addendum B); the Super Admin role itself can't be edited.
- **Platform super admin** acts through signed server-to-server calls with a signed `X-Platform-Actor` (no store session; audited as `platform:<id>`), platform host only.
- **Audit log** per store (`audit_events`): logins, failures, lockouts, password and invitation events, role/status changes; never passwords or tokens.
- **Email**: production must use `MAIL_TRANSPORT=smtp`; the development file transport writes `.eml` files with live single-use links to `tmp/mail/` (never enable it in production).
- **No login on the platform host.** Not yet: MFA/SSO (Phase 25), API tokens (21/24).

## 11. Store settings & integration secrets — Implemented (Phase 04)

Full design: [STORE_SETTINGS.md](STORE_SETTINGS.md).

- Store integration secrets (e.g. SMTP password) are **encrypted in the store's database** with XChaCha20-Poly1305; the key `TENANT_SETTINGS_KEY` is in the server environment only; ciphertext is bound to the store uuid and integration (copying it to another store makes it unusable). Behind a `SecretStore` interface for a future secrets manager.
- Secrets are **write-only**: never returned to the browser, never logged, never in audit events (only "replaced/removed" + field name), never in exception messages; tests scan responses, logs and audit rows.
- Connection tests run server-side, are rate-limited (5 / 10 min / integration / store) and return safe messages (no raw server responses).
- **Media storage**: one platform bucket, server credentials only (IAM role or server env); each store writes only under `<store uuid>/` through `TenantStorage`, which refuses path traversal; store admins cannot change bucket or folder.
- Google Maps keys are **browser keys** (public; restrict by HTTP referrer + API in Google Cloud); Google Analytics uses public IDs and loads only after consent by default; nothing is injected into admin pages.
- Store email uses the store's SMTP only when enabled and tested; a failure there is shown on the integration (no silent re-send from the platform address).
- New permissions `settings.*`, `integrations.*` are grantable by the Super Admin (P4-D4).
