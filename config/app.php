<?php

use App\Mailer\Transport\FileTransport;
use Cake\Cache\Engine\FileEngine;
use Cake\Database\Connection;
use Cake\Database\Driver\Mysql;
use App\Log\Formatter\RedactingJsonFormatter;
use Cake\Log\Engine\ConsoleLog;
use Cake\Log\Engine\FileLog;
use Cake\Mailer\Transport\SmtpTransport;
use function Cake\Core\env;

return [
    /*
     * Debug Level:
     *
     * Production Mode:
     * false: No error messages, errors, or warnings shown.
     *
     * Development Mode:
     * true: Errors and warnings shown.
     */
    'debug' => filter_var(env('DEBUG', false), FILTER_VALIDATE_BOOLEAN),

    /*
     * Configure basic information about the application.
     *
     * - namespace - The namespace to find app classes under.
     * - defaultLocale - The default locale for translation, formatting currencies and numbers, date and time.
     * - encoding - The encoding used for HTML + database connections.
     * - base - The base directory the app resides in. If false this
     *   will be auto-detected.
     * - dir - Name of app directory.
     * - webroot - The webroot directory.
     * - wwwRoot - The file path to webroot.
     * - baseUrl - To configure CakePHP to *not* use mod_rewrite and to
     *   use CakePHP pretty URLs, remove these .htaccess
     *   files:
     *      /.htaccess
     *      /webroot/.htaccess
     *   And uncomment the baseUrl key below.
     * - fullBaseUrl - SECURITY: A base URL to use for absolute links.
     *   IMPORTANT: This MUST be set in production to prevent Host Header Injection attacks
     *   that can compromise password reset and other security-critical features.
     *   Set this via APP_FULL_BASE_URL environment variable or directly in config.
     *   Example: 'https://example.com'
     *   When not set, the application will throw an exception in production mode.
     * - imageBaseUrl - Web path to the public images/ directory under webroot.
     * - cssBaseUrl - Web path to the public css/ directory under webroot.
     * - jsBaseUrl - Web path to the public js/ directory under webroot.
     * - paths - Configure paths for non class-based resources. Supports the
     *   `plugins`, `templates`, `locales` subkeys, which allow the definition of
     *   paths for plugins, view templates and locale files respectively.
     */
    'App' => [
        'namespace' => 'App',
        'encoding' => env('APP_ENCODING', 'UTF-8'),
        'defaultLocale' => env('APP_DEFAULT_LOCALE', 'en_US'),
        'defaultTimezone' => env('APP_DEFAULT_TIMEZONE', 'UTC'),
        'base' => false,
        'dir' => 'src',
        'webroot' => 'webroot',
        'wwwRoot' => WWW_ROOT,
        //'baseUrl' => env('SCRIPT_NAME'),
        'fullBaseUrl' => env('APP_FULL_BASE_URL', false),
        'imageBaseUrl' => 'img/',
        'cssBaseUrl' => 'css/',
        'jsBaseUrl' => 'js/',
        'paths' => [
            'plugins' => [ROOT . DS . 'plugins' . DS],
            'templates' => [ROOT . DS . 'templates' . DS],
            'locales' => [RESOURCES . 'locales' . DS],
        ],
    ],

    /*
     * Security and encryption configuration
     *
     * - salt - A random string used in security hashing methods.
     *   The salt value is also used as the encryption key.
     *   You should treat it as extremely sensitive data.
     */
    /*
     * Frontend assets (App\View\Helper\ViteHelper). When VITE_DEV_SERVER_URL is set
     * (e.g. http://localhost:5173) AND debug is on, assets load from the Vite dev
     * server with hot reload; otherwise from webroot/build/manifest.json.
     */
    'Vite' => [
        'devServerUrl' => env('VITE_DEV_SERVER_URL', null),
    ],

    'Security' => [
        'salt' => env('SECURITY_SALT'),
    ],

    /*
     * Multi-tenancy (Phase 02, docs/TENANT_ARCHITECTURE.md). All values from the environment.
     *
     * - platformHosts:      hosts that serve the platform itself (health, internal API), never a
     *                       store. Empty = the host of APP_FULL_BASE_URL.
     * - platformBaseDomain: base for platform subdomains (alpha.<base> -> websitename "alpha").
     * - credentialsKey:     base64 32-byte key that encrypts tenant DB passwords at rest.
     * - registryPushKeys:   "keyid:secret[,keyid:secret]" HMAC keys for Onboarding registry pushes.
     * - dbUserHost:         host part of tenant MySQL accounts created by dev provisioning.
     * - provisioner:        dev/test-only account that creates tenant DBs (tenant provision-dev).
     */
    'Tenancy' => [
        'platformHosts' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string)env('TENANCY_PLATFORM_HOSTS', '')),
        ))),
        'platformBaseDomain' => env('TENANCY_PLATFORM_BASE_DOMAIN', null),
        'credentialsKeyId' => env('TENANT_CREDENTIALS_KEY_ID', 'v1'),
        'credentialsKey' => env('TENANT_CREDENTIALS_KEY', null),
        'registryPushKeys' => env('REGISTRY_PUSH_KEYS', ''),
        'dbUserHost' => env('TENANT_DB_USER_HOST', 'localhost'),
        'provisioner' => [
            'username' => env('TENANT_PROVISIONER_USERNAME', null),
            'password' => env('TENANT_PROVISIONER_PASSWORD', null),
        ],
        // Seconds. Approved defaults (PHASE_02_PLAN.md §12).
        'cacheTtl' => 60,
        'negativeCacheTtl' => 30,
        'staleIfError' => 600,
        'signatureWindow' => 300,
        'retryAfter' => 300,
        'connectTimeout' => 3,
    ],

    /*
     * Authentication & authorization (Phase 03, docs/AUTH_ARCHITECTURE.md).
     * Approved defaults: PHASE_03_PLAN.md §15. Times in seconds.
     *
     * - urlScheme: scheme of links in emails (invitation, reset, verification). https in production.
     * - staff/customer: fully separate session systems (P3-D6): own cookie, own session table.
     * - lockout: per-account lock after `maxFailures` failures; the lock length doubles on every
     *   further `maxFailures` failures, up to `maxSeconds`.
     * - limits: [max attempts, window seconds] per IP / per email (rate_limit cache).
     */
    'Auth' => [
        'urlScheme' => env('APP_URL_SCHEME', 'https'),
        'staff' => [
            'cookie' => 'STAFFSESSID',
            'idleTimeout' => 1800,
            'absoluteTimeout' => 43200,
        ],
        'customer' => [
            'cookie' => 'CUSTSESSID',
            'idleTimeout' => 86400,
            'absoluteTimeout' => 2592000,
        ],
        'lockout' => [
            'maxFailures' => 5,
            'baseSeconds' => 900,
            'maxSeconds' => 86400,
        ],
        'limits' => [
            'login_ip' => [20, 900],
            'forgot_email' => [3, 3600],
            'forgot_ip' => [10, 3600],
            'register_ip' => [10, 3600],
            'register_email' => [3, 3600],
            'token_ip' => [20, 900],
            // Phase 04: integration connection tests, per integration per store.
            'integration_test' => [5, 600],
            // Phase 06: storefront contact / newsletter forms, per visitor IP and per store.
            'form_ip' => [5, 600],
            'form_store' => [200, 3600],
        ],
        'tokenTtl' => [
            'invitation' => 259200,
            'password_reset' => 3600,
            'email_verification' => 172800,
        ],
        'password' => [
            'minLength' => 12,
            'maxLength' => 200,
        ],
    ],

    /*
     * Store settings & integrations (Phase 04, docs/STORE_SETTINGS.md).
     *
     * - secretsKey: base64 32-byte key that encrypts store integration secrets (SMTP password, …)
     *   in each store's database (decision P4-D1). Separate from TENANT_CREDENTIALS_KEY.
     *   Losing it makes stored secrets unreadable; keep it in the secrets manager.
     * Connection tests are rate-limited by Auth.limits.integration_test (5 per 10 min).
     */
    'StoreSettings' => [
        'secretsKeyId' => env('TENANT_SETTINGS_KEY_ID', 'v1'),
        'secretsKey' => env('TENANT_SETTINGS_KEY', null),
    ],

    /*
     * Media storage: since Phase 05 Addendum A (decision P5-D8) each store configures its OWN S3
     * bucket, region, folder, CDN and keys in Settings -> Integrations -> Media storage (keys
     * encrypted with TENANT_SETTINGS_KEY). There is no server-wide bucket any more.
     */

    /*
     * Apply timestamps with the last modified time to static assets (js, css, images).
     * Will append a querystring parameter containing the time the file was modified.
     * This is useful for busting browser caches.
     *
     * Set to true to apply timestamps when debug is true. Set to 'force' to always
     * enable timestamping regardless of debug value.
     */
    'Asset' => [
        //'timestamp' => true,
        // 'cacheTime' => '+1 year'
    ],

    /*
     * Configure the cache adapters.
     */
    'Cache' => [
        'default' => [
            'className' => FileEngine::class,
            'path' => CACHE,
            'url' => env('CACHE_DEFAULT_URL', null),
        ],

        /*
         * Configure the cache used for general framework caching.
         * Translation cache files are stored with this configuration.
         * Duration will be set to '+2 minutes' in bootstrap.php when debug = true
         * If you set 'className' => 'Null' core cache will be disabled.
         */
        /*
         * Tenant registry lookups (host/uuid -> tenant record, credentials still encrypted).
         * Entries live for the stale-if-error window; freshness (60 s / 30 s) is decided in
         * CachedTenantRegistry. File engine is per server: use Redis before running more
         * than one web server (docs/TENANT_ARCHITECTURE.md).
         */
        'tenant_registry' => [
            'className' => FileEngine::class,
            'prefix' => 'tenant_registry_',
            'path' => CACHE . 'tenancy' . DS,
            'serialize' => true,
            'duration' => '+10 minutes',
            'url' => env('CACHE_TENANT_REGISTRY_URL', null),
        ],

        /*
         * Login / reset / register rate limits (Phase 03). Keys are hashed and include the
         * tenant uuid. File engine is per server: move to Redis before running more than one
         * web server (same note as tenant_registry).
         */
        'rate_limit' => [
            'className' => FileEngine::class,
            'prefix' => 'rate_limit_',
            'path' => CACHE . 'rate_limit' . DS,
            'serialize' => true,
            'duration' => '+1 day',
            'url' => env('CACHE_RATE_LIMIT_URL', null),
        ],

        /*
         * Rendered storefront menus (Phase 06, CR-03), per store and location. Cleared when a menu
         * changes or a page is published/archived. Short duration so a missed clear heals itself.
         */
        'storefront_menus' => [
            'className' => FileEngine::class,
            'prefix' => 'sf_menu_',
            'path' => CACHE . 'storefront' . DS,
            'serialize' => true,
            'duration' => '+10 minutes',
            'url' => env('CACHE_STOREFRONT_MENUS_URL', null),
        ],

        '_cake_translations_' => [
            'className' => FileEngine::class,
            'prefix' => 'myapp_cake_translations_',
            'path' => CACHE . 'persistent' . DS,
            'serialize' => true,
            'duration' => '+1 years',
            'url' => env('CACHE_CAKECORE_URL', null),
        ],

        /*
         * Configure the cache for model and datasource caches. This cache
         * configuration is used to store schema descriptions, and table listings
         * in connections.
         * Duration will be set to '+2 minutes' in bootstrap.php when debug = true
         */
        '_cake_model_' => [
            'className' => FileEngine::class,
            'prefix' => 'myapp_cake_model_',
            'path' => CACHE . 'models' . DS,
            'serialize' => true,
            'duration' => '+1 years',
            'url' => env('CACHE_CAKEMODEL_URL', null),
        ],
    ],

    /*
     * Configure the Error and Exception handlers used by your application.
     *
     * By default errors are displayed using Debugger, when debug is true and logged
     * by Cake\Log\Log when debug is false.
     *
     * In CLI environments exceptions will be printed to stderr with a backtrace.
     * In web environments an HTML page will be displayed for the exception.
     * With debug true, framework errors like Missing Controller will be displayed.
     * When debug is false, framework errors will be coerced into generic HTTP errors.
     *
     * Options:
     *
     * - `errorLevel` - int - The level of errors you are interested in capturing.
     * - `trace` - boolean - Whether backtraces should be included in
     *   logged errors/exceptions.
     * - `log` - boolean - Whether you want exceptions logged.
     * - `exceptionRenderer` - string - The class responsible for rendering uncaught exceptions.
     *   The chosen class will be used for both CLI and web environments. If you want different
     *   classes used in CLI and web environments you'll need to write that conditional logic as well.
     *   The conventional location for custom renderers is in `src/Error`. Your exception renderer needs to
     *   implement the `render()` method and return either a string or Http\Response.
     *   `errorRenderer` - string - The class responsible for rendering PHP errors. The selected
     *   class will be used for both web and CLI contexts. If you want different classes for each environment
     *   you'll need to write that conditional logic as well. Error renderers need to
     *   to implement the `Cake\Error\ErrorRendererInterface`.
     * - `skipLog` - array - List of exceptions to skip for logging. Exceptions that
     *   extend one of the listed exceptions will also be skipped for logging.
     *   E.g.:
     *   `'skipLog' => ['Cake\Http\Exception\NotFoundException', 'Cake\Http\Exception\UnauthorizedException']`
     * - `extraFatalErrorMemory` - int - The number of megabytes to increase the memory limit by
     *   when a fatal error is encountered. This allows
     *   breathing room to complete logging or error handling.
     * - `ignoredDeprecationPaths` - array - A list of glob-compatible file paths that deprecations
     *   should be ignored in. Use this to ignore deprecations for plugins or parts of
     *   your application that still emits deprecations.
     * - `traceFormat` - when logging errors, List of `'array'`, `'points'`, `'shortPoints'`, defaults to `shortPoints`.
     */
    'Error' => [
        'errorLevel' => E_ALL,
        // Expected client errors are not application faults; logging them as errors with
        // stack traces would bury real problems. (Auth failures are audited separately, Phase 03.)
        'skipLog' => [
            \Cake\Http\Exception\NotFoundException::class,
            \Cake\Http\Exception\MethodNotAllowedException::class,
            \Cake\Http\Exception\MissingControllerException::class,
            \Cake\Routing\Exception\MissingRouteException::class,
            // Expected outcomes, not faults (random-host scans would flood the error log).
            \App\Tenancy\Exception\TenantNotFoundException::class,
            \App\Tenancy\Exception\TenantSuspendedException::class,
            // Phase 03: authentication/authorization failures are audited (audit_events), not errors.
            \Authentication\Authenticator\UnauthenticatedException::class,
            \Authorization\Exception\ForbiddenException::class,
        ],
        'log' => true,
        'trace' => true,
        'ignoredDeprecationPaths' => [],
        'traceFormat' => null,
        // JSON envelope for /api/*, HTML pages elsewhere.
        'exceptionRenderer' => \App\Error\AppExceptionRenderer::class,
    ],

    /*
     * Debugger configuration
     *
     * Define development error values for Cake\Error\Debugger
     *
     * - `editor` Set the editor URL format you want to use.
     *   By default atom, emacs, macvim, phpstorm, sublime, textmate, and vscode are
     *   available. You can add additional editor link formats using
     *   `Debugger::addEditor()` during your application bootstrap.
     * - `editorBasePath` - The base path to your project for editor integration.
     *   Used to generate file links in stack traces.
     * - `outputMask` A mapping of `key` to `replacement` values that
     *   `Debugger` should replace in dumped data and logs generated by `Debugger`.
     */
    'Debugger' => [
        'editor' => 'phpstorm',
    ],

    /*
     * Email configuration.
     *
     * By defining transports separately from delivery profiles you can easily
     * re-use transport configuration across multiple profiles.
     *
     * You can specify multiple configurations for production, development and
     * testing.
     *
     * Each transport needs a `className`. Valid options are as follows:
     *
     *  Mail   - Send using PHP mail function
     *  Smtp   - Send using SMTP
     *  Debug  - Do not send the email, just return the result
     *
     * You can add custom transports (or override existing transports) by adding the
     * appropriate file to src/Mailer/Transport. Transports should be named
     * 'YourTransport.php', where 'Your' is the name of the transport.
     */
    'EmailTransport' => [
        /*
         * Phase 03: MAIL_TRANSPORT=file (default; development) writes every message as an .eml file
         * to tmp/mail/ so invitation/reset links can be opened locally. MAIL_TRANSPORT=smtp uses the
         * SMTP_* settings (required in production). Tests swap in Cake's test transport.
         */
        'default' => env('MAIL_TRANSPORT', 'file') === 'smtp'
            ? [
                'className' => SmtpTransport::class,
                'host' => env('SMTP_HOST', 'localhost'),
                'port' => (int)env('SMTP_PORT', '587'),
                'timeout' => 30,
                'username' => env('SMTP_USERNAME', null),
                'password' => env('SMTP_PASSWORD', null),
                'client' => null,
                'tls' => filter_var(env('SMTP_TLS', 'true'), FILTER_VALIDATE_BOOLEAN),
            ]
            : [
                'className' => FileTransport::class,
                'path' => TMP . 'mail' . DS,
            ],
    ],

    /*
     * Email delivery profiles
     *
     * Delivery profiles allow you to predefine various properties about email
     * messages from your application and give the settings a name. This saves
     * duplication across your application and makes maintenance and development
     * easier. Each profile accepts a number of keys. See `Cake\Mailer\Mailer`
     * for more information.
     */
    'Email' => [
        'default' => [
            'transport' => 'default',
            'from' => [(string)env('MAIL_FROM_ADDRESS', 'no-reply@shopify.local') => (string)env('MAIL_FROM_NAME', 'Store')],
            /*
             * Will by default be set to config value of App.encoding, if that exists otherwise to UTF-8.
             */
            //'charset' => 'utf-8',
            //'headerCharset' => 'utf-8',
        ],
    ],

    /*
     * Connection information used by the ORM to connect
     * to your application's datastores.
     *
     * ### Notes
     * - Drivers include Mysql Postgres Sqlite Sqlserver
     *   See vendor\cakephp\cakephp\src\Database\Driver for the complete list
     * - Do not use periods in database name - it may lead to errors.
     *   See https://github.com/cakephp/cakephp/issues/6471 for details.
     * - 'encoding' is recommended to be set to full UTF-8 4-Byte support.
     *   E.g set it to 'utf8mb4' in MariaDB and MySQL and 'utf8' for any
     *   other RDBMS.
     */
    'Datasources' => [
        /*
         * Core (non-tenant) database. Credentials come ONLY from environment
         * variables (config/.env in development). Never put credentials here.
         *
         * - default:  runtime connection, DML-only user (ecom_app).
         * - migrator: schema changes only, used via `bin/cake migrations migrate -c migrator`.
         * - test:     PHPUnit fixtures (needs DDL on the test database only).
         *
         * Tenant databases are NOT configured here. Per-request tenant connections
         * are created by the tenant connection manager (Phase 02).
         */
        'default' => [
            'className' => Connection::class,
            'driver' => Mysql::class,
            'persistent' => false,
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'ecommerce_core_dev'),
            'username' => env('DB_USERNAME', ''),
            'password' => env('DB_PASSWORD', ''),
            'timezone' => 'UTC',
            'encoding' => 'utf8mb4',
            'flags' => [PDO::ATTR_TIMEOUT => 3],
            'cacheMetadata' => true,
            'log' => false,
            'quoteIdentifiers' => false,
        ],

        'migrator' => [
            'className' => Connection::class,
            'driver' => Mysql::class,
            'persistent' => false,
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'ecommerce_core_dev'),
            'username' => env('DB_MIGRATOR_USERNAME', ''),
            'password' => env('DB_MIGRATOR_PASSWORD', ''),
            'timezone' => 'UTC',
            'encoding' => 'utf8mb4',
            'flags' => [PDO::ATTR_TIMEOUT => 3],
            'cacheMetadata' => false,
            'log' => false,
            'quoteIdentifiers' => false,
        ],

        'test' => [
            'className' => Connection::class,
            'driver' => Mysql::class,
            'persistent' => false,
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_TEST_DATABASE', 'ecommerce_core_test'),
            'username' => env('DB_TEST_USERNAME', ''),
            'password' => env('DB_TEST_PASSWORD', ''),
            'timezone' => 'UTC',
            'encoding' => 'utf8mb4',
            'flags' => [PDO::ATTR_TIMEOUT => 3],
            'cacheMetadata' => true,
            'quoteIdentifiers' => false,
            'log' => false,
        ],
    ],

    /*
     * Configures logging options
     */
    /*
     * Structured JSON-lines logs (App\Log\Formatter\RedactingJsonFormatter):
     * request_id included, sensitive context keys redacted.
     * LOG_DRIVER=file   -> logs/{debug,error,queries}.log (default, local/VM)
     * LOG_DRIVER=stdout -> stdout (containers / GCP Cloud Logging)
     */
    'Log' => [
        'debug' => [
            'className' => env('LOG_DRIVER', 'file') === 'stdout' ? ConsoleLog::class : FileLog::class,
            'path' => LOGS,
            'file' => 'debug',
            'stream' => 'php://stdout',
            'formatter' => ['className' => RedactingJsonFormatter::class],
            'scopes' => null,
            'levels' => ['notice', 'info', 'debug'],
        ],
        'error' => [
            'className' => env('LOG_DRIVER', 'file') === 'stdout' ? ConsoleLog::class : FileLog::class,
            'path' => LOGS,
            'file' => 'error',
            'stream' => 'php://stdout',
            'formatter' => ['className' => RedactingJsonFormatter::class],
            'scopes' => null,
            'levels' => ['warning', 'error', 'critical', 'alert', 'emergency'],
        ],
        // Enable per datasource with 'log' => true (development only: queries may contain personal data).
        'queries' => [
            'className' => env('LOG_DRIVER', 'file') === 'stdout' ? ConsoleLog::class : FileLog::class,
            'path' => LOGS,
            'file' => 'queries',
            'stream' => 'php://stdout',
            'formatter' => ['className' => RedactingJsonFormatter::class, 'channel' => 'sql'],
            'scopes' => ['cake.database.queries'],
        ],
    ],

    /*
     * Session configuration.
     *
     * Contains an array of settings to use for session configuration. The
     * `defaults` key is used to define a default preset to use for sessions, any
     * settings declared here will override the settings of the default config.
     *
     * ## Options
     *
     * - `cookie` - The name of the cookie to use. Defaults to value set for `session.name` php.ini config.
     *    Avoid using `.` in cookie names, as PHP will drop sessions from cookies with `.` in the name.
     * - `cookiePath` - The url path for which session cookie is set. Maps to the
     *   `session.cookie_path` php.ini config. Defaults to base path of app.
     * - `timeout` - The time in minutes a session can be 'idle'. If no request is received in
     *    this duration, the session will be expired and rotated. Pass 0 to disable idle timeout checks.
     * - `defaults` - The default configuration set to use as a basis for your session.
     *    There are four built-in options: php, cake, cache, database.
     * - `handler` - Can be used to enable a custom session handler. Expects an
     *    array with at least the `engine` key, being the name of the Session engine
     *    class to use for managing the session. CakePHP bundles the `CacheSession`
     *    and `DatabaseSession` engines.
     * - `ini` - An associative array of additional 'session.*` ini values to set.
     *
     * Within the `ini` key, you will likely want to define:
     *
     * - `session.cookie_lifetime` - The number of seconds that cookies are valid for. This
     *    should be longer than `Session.timeout`.
     * - `session.gc_maxlifetime` - The number of seconds after which a session is considered 'garbage'
     *    that can be deleted by PHP's session cleanup behavior. This value should be greater than both
     *    `Sesssion.timeout` and `session.cookie_lifetime`.
     *
     * The built-in `defaults` options are:
     *
     * - 'php' - Uses settings defined in your php.ini.
     * - 'cake' - Saves session files in CakePHP's /tmp directory.
     * - 'database' - Uses CakePHP's database sessions.
     * - 'cache' - Use the Cache class to save sessions.
     *
     * To define a custom session handler, save it at src/Http/Session/<name>.php.
     * Make sure the class implements PHP's `SessionHandlerInterface` and set
     * Session.handler to <name>
     *
     * To use database sessions, load the SQL file located at config/schema/sessions.sql
     */
    'Session' => [
        'defaults' => 'php',
    ],

    /**
     * DebugKit configuration.
     *
     * Contains an array of configurations to apply to the DebugKit plugin, if loaded.
     * Documentation: https://book.cakephp.org/debugkit/5/en/index.html#configuration
     *
     * ## Options
     *
     *  - `panels` - Enable or disable panels. The key is the panel name, and the value is true to enable,
     *     or false to disable.
     *  - `includeSchemaReflection` - Set to true to enable logging of schema reflection queries. Disabled by default.
     *  - `safeTld` - Set an array of whitelisted TLDs for local development.
     *  - `forceEnable` - Force DebugKit to display. Careful with this, it is usually safer to simply whitelist
     *     your local TLDs.
     *  - `ignorePathsPattern` - Regex pattern (including delimiter) to ignore paths.
     *     DebugKit won’t save data for request URLs that match this regex.
     *  - `ignoreAuthorization` - Set to true to ignore Cake Authorization plugin for DebugKit requests.
     *     Disabled by default.
     *  - `maxDepth` - Defines how many levels of nested data should be shown in general for debug output.
     *     Default is 5. WARNING: Increasing the max depth level can lead to an out of memory error.
     *  - `variablesPanelMaxDepth` - Defines how many levels of nested data should be shown in the variables tab.
     *     Default is 5. WARNING: Increasing the max depth level can lead to an out of memory error.
     */
    'DebugKit' => [
        'forceEnable' => filter_var(env('DEBUG_KIT_FORCE_ENABLE', false), FILTER_VALIDATE_BOOLEAN),
        'safeTld' => env('DEBUG_KIT_SAFE_TLD', null),
        'ignoreAuthorization' => env('DEBUG_KIT_IGNORE_AUTHORIZATION', false),
    ],

    /**
     * TestSuite configuration.
     *
     * ## Options
     *
     *  - `errorLevel` - Defaults to `E_ALL`. Can be set to `false` to disable overwrite error level.
     *  - `fixtureStrategy` - Defaults to TruncateStrategy. Can be set to any class implementing FixtureStrategyInterface.
     */
    'TestSuite' => [
        'errorLevel' => null,
        'fixtureStrategy' => null,
    ],
];
