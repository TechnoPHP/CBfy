# Dependencies and why we have them

Every **runtime** dependency must be listed here with its purpose (user request, Phase 02). Add a row in the same change that adds the package; remove the row when the package goes.

## PHP (composer `require`)

| Package | Since | Purpose | Used in |
|---|---|---|---|
| `cakephp/cakephp` 5.4 | 01 | Web framework (routing, ORM, middleware, console, i18n) | everywhere |
| `cakephp/migrations` 5.2 | 01 | Versioned, reversible schema changes for the core DB and each tenant DB | `config/Migrations`, `config/Migrations/Tenant`, `bin/cake tenant migrate` |
| `cakephp/plugin-installer` | 01 | Installs CakePHP plugins into the right place (skeleton requirement) | composer |
| `mobiledetect/mobiledetectlib` | 01 (skeleton) | Mobile request detectors (`$request->is('mobile')`) from the CakePHP skeleton; candidate for removal if unused by the storefront | `config/bootstrap.php` |
| `cakephp/authentication` ^3.0 | **03** | Official authentication middleware, identity object and authenticator/persistence interfaces. The app plugs in its own tenant-database session authenticator (one per realm: store admins, customers). Avoids hand-rolled login plumbing | `src/Auth/AuthServiceProvider.php`, `src/Auth/Authenticator/TenantSessionAuthenticator.php`, `config/routes.php` |
| `cakephp/authorization` ^3.0 | **03** | Official policy layer: request policy on every admin route plus the "every request was authorized" check (`requireAuthorizationCheck`) | `src/Policy/RequestPolicy.php`, `config/routes.php` |
| `aws/aws-sdk-php` ^3.0 | **04** | Official AWS SDK: server-side media storage restricted to each store's folder (`TenantStorage`) and the storage connection test; product images (Phase 07) build on it. `MockHandler` keeps tests offline. Brings `guzzlehttp/*`, `mtdowling/jmespath.php`, `aws/aws-crt-php` | `src/Storage/TenantStorage.php`, `src/Settings/Integration/StorageTester.php` |
| `jeremykendall/php-domain-parser` ^6.4 | **02** | Public Suffix List parsing so the tenant DB name uses the registrable label without the suffix (`mystore.co.in` → `tnt_mystore`, not `tnt_co`). Needs `ext-intl`. Snapshot of the list: `resources/psl/public_suffix_list.dat` | `src/Tenancy/TenantDatabaseNamer.php` |

PHP extensions relied on: `pdo_mysql`, `mbstring`, `intl` (IDN + PSL), `sodium` (tenant credential encryption, Phase 02).

### Updating the Public Suffix List snapshot

The list changes a few times a month; only **new** stores are affected (existing DB names never change).

```bash
curl -sSfL -o resources/psl/public_suffix_list.dat https://publicsuffix.org/list/public_suffix_list.dat
vendor/bin/phpunit tests/TestCase/Tenancy/TenantDatabaseNamerTest.php
```

Commit the new file with its date. The Onboarding app must use the same snapshot (or newer) so both apps derive the same names.

## PHP (composer `require-dev`)

Test and quality tooling only (PHPUnit, PHPStan, PHPCS + CakePHP standard, DebugKit, Bake, dotenv loader). Not installed in production (`composer install --no-dev`).

## Frontend (npm `dependencies`)

| Package | Purpose |
|---|---|
| `react`, `react-dom` | UI library for the store admin SPA |
| `react-router` | Client-side routing under `/admin/*` |
| `bootstrap` | Styling (Sass build) and components, per master requirements |

`devDependencies` (Vite, TypeScript, Vitest, Testing Library, oxlint, Sass, types) are build/test tools; they are not shipped to browsers except as compiled output.

## Phase 05

No new dependencies.
- The storefront uses the existing Bootstrap (SCSS per layout and `bootstrap/js/dist/collapse` + `offcanvas`), Vite (extra build entries), PHP `fileinfo` and GD (`getimagesizefromstring`) for upload checks.
- Tests use the AWS SDK `MockHandler` and `laminas/laminas-diactoros` `UploadedFile` (already installed through CakePHP).

## Phase 06

| Package | Version | Licence | Why |
|---|---|---|---|
| `ezyang/htmlpurifier` (composer) | ^4.18 (4.19.1) | LGPL-2.1-or-later | cleans rich text from the page builder on the server (allowlist in `App\Cms\RichText`) |
| `@dnd-kit/core`, `@dnd-kit/sortable`, `@dnd-kit/utilities` (npm) | 6.3.1, 10.0.0, 3.2.2 | MIT | accessible drag and drop in the page builder and the menu editor (mouse, touch, keyboard) |
| `@tiptap/react`, `@tiptap/core`, `@tiptap/pm`, `@tiptap/starter-kit` (npm) | 3.35.1 | MIT | rich-text editor in the page builder (StarterKit 3 includes Link and Underline) |

The page builder is a separate chunk (`PageEditor-*.js`), loaded only on its own screen.
