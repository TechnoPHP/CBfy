<?php
declare(strict_types=1);

namespace App\Tenancy;

use App\Middleware\TenantResolutionMiddleware;
use App\Tenancy\Provisioning\DevTenantProvisioner;
use App\Tenancy\Registry\CachedTenantRegistry;
use App\Tenancy\Registry\DatabaseTenantRegistry;
use App\Tenancy\Registry\TenantRegistryWriter;
use Cake\Core\Configure;

/**
 * Builds tenancy services from configuration for console commands and tests
 * (web requests get the same services from the DI container in Application::services()).
 */
final class TenancyFactory
{
    /**
     * @return \App\Tenancy\CredentialCipher
     */
    public static function cipher(): CredentialCipher
    {
        return CredentialCipher::fromConfig((array)Configure::read('Tenancy'));
    }

    /**
     * @return \App\Tenancy\Registry\CachedTenantRegistry
     */
    public static function registry(): CachedTenantRegistry
    {
        return new CachedTenantRegistry(
            new DatabaseTenantRegistry('default'),
            'tenant_registry',
            (int)Configure::read('Tenancy.cacheTtl', 60),
            (int)Configure::read('Tenancy.negativeCacheTtl', 30),
            (int)Configure::read('Tenancy.staleIfError', 600),
        );
    }

    /**
     * @return list<string>
     */
    public static function platformHosts(): array
    {
        return TenantResolutionMiddleware::platformHosts(
            (array)Configure::read('Tenancy.platformHosts', []),
            Configure::read('App.fullBaseUrl'),
        );
    }

    /**
     * @return \App\Tenancy\Registry\TenantRegistryWriter
     */
    public static function writer(): TenantRegistryWriter
    {
        return new TenantRegistryWriter(self::cipher(), self::registry(), self::platformHosts());
    }

    /**
     * @return \App\Tenancy\TenantDatabaseNamer
     */
    public static function namer(): TenantDatabaseNamer
    {
        $base = Configure::read('Tenancy.platformBaseDomain');

        return TenantDatabaseNamer::withBundledList(is_string($base) ? $base : null);
    }

    /**
     * Dev/test-only provisioner (refuses in other environments).
     *
     * @return \App\Tenancy\Provisioning\DevTenantProvisioner
     */
    public static function devProvisioner(): DevTenantProvisioner
    {
        return DevTenantProvisioner::connect(
            (string)env('APP_ENV', 'production'),
            (string)env('DB_HOST', '127.0.0.1'),
            (int)env('DB_PORT', '3306'),
            Configure::read('Tenancy.provisioner.username'),
            Configure::read('Tenancy.provisioner.password'),
            (string)Configure::read('Tenancy.dbUserHost', 'localhost'),
        );
    }
}
