<?php
declare(strict_types=1);

namespace App;

use App\Auth\AuditLogger;
use App\Auth\AuthNotifier;
use App\Auth\IdentityLoader;
use App\Auth\RateLimiter;
use App\Auth\Session\SessionStore;
use App\Auth\TokenService;
use App\Cms\Forms\FormInboxService;
use App\Cms\Forms\FormSubmissionService;
use App\Cms\Menu\MenuService;
use App\Cms\PageService;
use App\Cms\RedirectService;
use App\Cms\Render\PageRenderer;
use App\Cms\Widgets\WidgetRegistry;
use App\Middleware\RequestIdMiddleware;
use App\Middleware\TenantResolutionMiddleware;
use App\Service\Auth\CustomerAccountService;
use App\Service\Auth\LoginService;
use App\Service\Auth\PasswordService;
use App\Service\Auth\RoleService;
use App\Service\Auth\StaffAccountService;
use App\Service\Health\DatabaseHealthCheck;
use App\Service\Health\HealthCheckService;
use App\Service\Health\TenantDatabaseHealthCheck;
use App\Settings\AddressService;
use App\Settings\DashboardService;
use App\Settings\Integration\IntegrationService;
use App\Settings\Integration\SmtpTester;
use App\Settings\Integration\StorageTester;
use App\Settings\Secret\EncryptedSecretStore;
use App\Settings\Secret\SecretStore;
use App\Settings\SettingsService;
use App\Storage\TenantStorageFactory;
use App\Storefront\Design\DesignCatalog;
use App\Storefront\Design\DesignService;
use App\Storefront\Design\FileDesignCatalog;
use App\Storefront\Design\StorefrontAssetService;
use App\Storefront\Design\StoreThemeService;
use App\Storefront\StaffViewer;
use App\Storefront\StorefrontPage;
use App\Storefront\StorefrontRenderer;
use App\Tenancy\CredentialCipher;
use App\Tenancy\Registry\CachedTenantRegistry;
use App\Tenancy\Registry\DatabaseTenantRegistry;
use App\Tenancy\Registry\TenantRegistryInterface;
use App\Tenancy\Registry\TenantRegistryWriter;
use App\Tenancy\TenancyFactory;
use App\Tenancy\TenantConnectionManager;
use App\Tenancy\TenantMigrator;
use App\Tenancy\TenantScope;
use Cake\Core\Configure;
use Cake\Core\ContainerInterface;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\Datasource\FactoryLocator;
use Cake\Error\Middleware\ErrorHandlerMiddleware;
use Cake\Event\EventManagerInterface;
use Cake\Http\BaseApplication;
use Cake\Http\Middleware\BodyParserMiddleware;
use Cake\Http\MiddlewareQueue;
use Cake\ORM\Locator\TableLocator;
use Cake\Routing\Middleware\AssetMiddleware;
use Cake\Routing\Middleware\RoutingMiddleware;

/**
 * Application setup: bootstrap, middleware, DI container, events.
 */
class Application extends BaseApplication
{
    /**
     * Bootstrap.
     *
     * @return void
     */
    public function bootstrap(): void
    {
        parent::bootstrap();

        // No implicit Table classes: every table must have an explicit class.
        FactoryLocator::add(
            'Table',
            (new TableLocator())->allowFallbackClass(false),
        );
    }

    /**
     * Global middleware, outermost first.
     *
     * CSRF is NOT global: config/routes.php applies it to the web scope and (Phase 03, cookie
     * sessions) to /api/v1. The signed internal API uses no cookies and is not CSRF-protected.
     * Authentication/authorization are route-scoped too: /api/v1/admin (staff realm only) and
     * /api/v1/customer (customer realm only).
     *
     * @param \Cake\Http\MiddlewareQueue $middlewareQueue The middleware queue.
     * @return \Cake\Http\MiddlewareQueue
     */
    public function middleware(MiddlewareQueue $middlewareQueue): MiddlewareQueue
    {
        $middlewareQueue
            // Outermost: every response, including error responses, gets X-Request-Id.
            ->add(new RequestIdMiddleware())
            // Converts exceptions into HTML pages or, for /api/*, the JSON error envelope.
            ->add(new ErrorHandlerMiddleware(Configure::read('Error'), $this))
            // Tenant resolution from the Host header. Also the Host header allow-list
            // (platform hosts + active registry domains). Clears tenant state in `finally`.
            ->add($this->tenantResolutionMiddleware())
            ->add(new AssetMiddleware([
                'cacheTime' => Configure::read('Asset.cacheTime'),
            ]))
            // Parse JSON bodies before routing so route-scoped middleware sees parsed data.
            ->add(new BodyParserMiddleware())
            ->add(new RoutingMiddleware($this));

        return $middlewareQueue;
    }

    /**
     * Register application services.
     *
     * @param \Cake\Core\ContainerInterface $container The container.
     * @return void
     */
    public function services(ContainerInterface $container): void
    {
        $container->add(HealthCheckService::class, function (): HealthCheckService {
            $connection = ConnectionManager::get('default');
            assert($connection instanceof Connection);
            $checks = [new DatabaseHealthCheck($connection)];
            // On a tenant host, readiness also covers that store's database.
            if (TenantConnectionManager::isActive()) {
                $checks[] = new TenantDatabaseHealthCheck();
            }

            return new HealthCheckService($checks);
        });

        // Tenancy (Phase 02).
        $container->addShared(CredentialCipher::class, function (): CredentialCipher {
            return CredentialCipher::fromConfig((array)Configure::read('Tenancy'));
        });
        $container->addShared(CachedTenantRegistry::class, function (): CachedTenantRegistry {
            return new CachedTenantRegistry(
                new DatabaseTenantRegistry('default'),
                'tenant_registry',
                (int)Configure::read('Tenancy.cacheTtl', 60),
                (int)Configure::read('Tenancy.negativeCacheTtl', 30),
                (int)Configure::read('Tenancy.staleIfError', 600),
            );
        });
        $container->addShared(TenantRegistryInterface::class, function () use ($container): TenantRegistryInterface {
            return $container->get(CachedTenantRegistry::class);
        });
        $container->add(TenantRegistryWriter::class, function () use ($container): TenantRegistryWriter {
            return new TenantRegistryWriter(
                $container->get(CredentialCipher::class),
                $container->get(CachedTenantRegistry::class),
                TenancyFactory::platformHosts(),
            );
        });
        $container->add(TenantMigrator::class, function () use ($container): TenantMigrator {
            return new TenantMigrator($container->get(CredentialCipher::class));
        });
        $container->add(TenantScope::class, function () use ($container): TenantScope {
            return new TenantScope(
                $container->get(TenantRegistryInterface::class),
                $container->get(CredentialCipher::class),
            );
        });

        // Authentication & authorization (Phase 03). Stateless helpers; the tenant comes from
        // TenantContextHolder / TenantConnectionManager at call time.
        $container->add(SessionStore::class);
        $container->add(IdentityLoader::class);
        $container->add(TokenService::class);
        $container->add(AuditLogger::class);
        // Store settings & integrations (Phase 04).
        $container->addShared(SecretStore::class, fn(): SecretStore => EncryptedSecretStore::fromConfig());
        $container->add(SmtpTester::class);
        $container->add(StorageTester::class);
        $container->add(IntegrationService::class)
            ->addArgument(SecretStore::class)
            ->addArgument(AuditLogger::class)
            ->addArgument(RateLimiter::class)
            ->addArgument(SmtpTester::class)
            ->addArgument(StorageTester::class);
        $container->add(SettingsService::class)->addArgument(AuditLogger::class);
        $container->add(AddressService::class)->addArgument(AuditLogger::class);
        $container->add(DashboardService::class)->addArgument(SettingsService::class);
        $container->add(AuthNotifier::class)->addArgument(IntegrationService::class);
        // Storefront design (Phase 05).
        $container->addShared(DesignCatalog::class, fn(): DesignCatalog => new FileDesignCatalog());
        $container->add(TenantStorageFactory::class)->addArgument(IntegrationService::class);
        $container->add(StoreThemeService::class)
            ->addArgument(DesignCatalog::class)
            ->addArgument(AuditLogger::class);
        $container->add(DesignService::class)
            ->addArgument(DesignCatalog::class)
            ->addArgument(StoreThemeService::class)
            ->addArgument(AuditLogger::class);
        $container->add(StorefrontAssetService::class)
            ->addArgument(TenantStorageFactory::class)
            ->addArgument(IntegrationService::class)
            ->addArgument(DesignCatalog::class)
            ->addArgument(AuditLogger::class);
        $container->add(StaffViewer::class)
            ->addArgument(SessionStore::class)
            ->addArgument(IdentityLoader::class);
        // CMS & page builder (Phase 06).
        $container->addShared(WidgetRegistry::class, fn(): WidgetRegistry => new WidgetRegistry());
        $container->add(RedirectService::class)->addArgument(AuditLogger::class);
        $container->add(PageService::class)
            ->addArgument(WidgetRegistry::class)
            ->addArgument(RedirectService::class)
            ->addArgument(StorefrontAssetService::class)
            ->addArgument(SettingsService::class)
            ->addArgument(DesignService::class)
            ->addArgument(AuditLogger::class);
        $container->add(MenuService::class)
            ->addArgument(PageService::class)
            ->addArgument(AddressService::class)
            ->addArgument(AuditLogger::class);
        $container->add(PageRenderer::class)
            ->addArgument(WidgetRegistry::class)
            ->addArgument(PageService::class)
            ->addArgument(StorefrontAssetService::class)
            ->addArgument(AddressService::class)
            ->addArgument(IntegrationService::class);
        $container->add(FormSubmissionService::class)
            ->addArgument(PageService::class)
            ->addArgument(RateLimiter::class)
            ->addArgument(SettingsService::class)
            ->addArgument(IntegrationService::class);
        $container->add(FormInboxService::class)->addArgument(AuditLogger::class);
        $container->add(StorefrontRenderer::class)
            ->addArgument(DesignCatalog::class)
            ->addArgument(SettingsService::class)
            ->addArgument(AddressService::class)
            ->addArgument(StorefrontAssetService::class)
            ->addArgument(MenuService::class);
        $container->add(StorefrontPage::class)
            ->addArgument(DesignService::class)
            ->addArgument(StorefrontRenderer::class)
            ->addArgument(StaffViewer::class)
            ->addArgument(SettingsService::class)
            ->addArgument(TenantStorageFactory::class)
            ->addArgument(PageService::class)
            ->addArgument(PageRenderer::class)
            ->addArgument(RedirectService::class);
        $container->add(RateLimiter::class, fn(): RateLimiter => new RateLimiter('rate_limit'));
        $container->add(LoginService::class)
            ->addArgument(RateLimiter::class)
            ->addArgument(AuditLogger::class);
        $container->add(PasswordService::class)
            ->addArgument(TokenService::class)
            ->addArgument(SessionStore::class)
            ->addArgument(RateLimiter::class)
            ->addArgument(AuditLogger::class)
            ->addArgument(AuthNotifier::class);
        $container->add(StaffAccountService::class)
            ->addArgument(TokenService::class)
            ->addArgument(SessionStore::class)
            ->addArgument(AuditLogger::class)
            ->addArgument(AuthNotifier::class);
        $container->add(RoleService::class)
            ->addArgument(AuditLogger::class);
        $container->add(CustomerAccountService::class)
            ->addArgument(TokenService::class)
            ->addArgument(RateLimiter::class)
            ->addArgument(AuditLogger::class)
            ->addArgument(AuthNotifier::class);
    }

    /**
     * Tenant resolution middleware built from config and the container.
     *
     * @return \App\Middleware\TenantResolutionMiddleware
     */
    protected function tenantResolutionMiddleware(): TenantResolutionMiddleware
    {
        $container = $this->getContainer();

        return new TenantResolutionMiddleware(
            $container->get(TenantRegistryInterface::class),
            fn(): CredentialCipher => $container->get(CredentialCipher::class),
            TenancyFactory::platformHosts(),
        );
    }

    /**
     * Events.
     *
     * @param \Cake\Event\EventManagerInterface $eventManager Event manager.
     * @return \Cake\Event\EventManagerInterface
     */
    public function events(EventManagerInterface $eventManager): EventManagerInterface
    {
        return $eventManager;
    }
}
