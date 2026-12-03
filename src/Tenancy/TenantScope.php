<?php
declare(strict_types=1);

namespace App\Tenancy;

use App\Tenancy\Exception\TenantNotFoundException;
use App\Tenancy\Registry\TenantRecord;
use App\Tenancy\Registry\TenantRegistryInterface;
use Closure;
use LogicException;

/**
 * Runs code for one tenant outside an HTTP request (queue workers, CLI, scheduled jobs).
 *
 * Jobs carry only the tenant uuid. run() resolves it through the registry, applies the
 * same status policy as web requests, sets the tenant context and connection, and ALWAYS
 * clears both afterwards, even when the callback throws. Nesting is refused.
 *
 * Usage: $scope->run($job->tenantUuid, fn (TenantContext $t) => $service->handle($job));
 */
final class TenantScope
{
    /**
     * @param \App\Tenancy\Registry\TenantRegistryInterface $registry Registry.
     * @param \App\Tenancy\CredentialCipher $cipher Cipher.
     */
    public function __construct(
        private readonly TenantRegistryInterface $registry,
        private readonly CredentialCipher $cipher,
    ) {
    }

    /**
     * @template T
     * @param string $tenantUuid Tenant uuid.
     * @param callable(\App\Tenancy\TenantContext): T $callback Work to do for the tenant.
     * @return T
     */
    public function run(string $tenantUuid, callable $callback): mixed
    {
        return $this->enter($tenantUuid, $callback, false);
    }

    /**
     * Like run(), but for provisioning work on a store that is not active yet (the signed
     * setup API creating the first Owner while the store is `provisioning`). Only terminated
     * tenants are refused. Never use this for customer- or staff-facing work.
     *
     * @template T
     * @param string $tenantUuid Tenant uuid.
     * @param callable(\App\Tenancy\TenantContext): T $callback Work to do for the tenant.
     * @return T
     */
    public function runForProvisioning(string $tenantUuid, callable $callback): mixed
    {
        return $this->enter($tenantUuid, $callback, true);
    }

    /**
     * @template T
     * @param string $tenantUuid Tenant uuid.
     * @param callable(\App\Tenancy\TenantContext): T $callback Work.
     * @param bool $anyLiveStatus Skip the status policy (terminated is still refused).
     * @return T
     */
    private function enter(string $tenantUuid, callable $callback, bool $anyLiveStatus): mixed
    {
        if (TenantContextHolder::current() !== null || TenantConnectionManager::isActive()) {
            throw new LogicException('TenantScope::run() cannot be nested or used inside a tenant request.');
        }
        $record = $this->registry->findByUuid($tenantUuid) ?? throw new TenantNotFoundException();
        if ($anyLiveStatus && $record->status === TenantStatus::Terminated) {
            throw new TenantNotFoundException();
        }
        $rejection = $anyLiveStatus ? null : TenantStatusPolicy::rejectionFor($record->status);
        if ($rejection !== null) {
            throw $rejection;
        }

        $context = $record->toContext(null);
        try {
            TenantContextHolder::set($context);
            TenantConnectionManager::activate($context, self::credentialLoader($record, $this->cipher));

            return $callback($context);
        } finally {
            TenantConnectionManager::release();
            TenantContextHolder::clear();
        }
    }

    /**
     * Lazy loader for the tenant's RUNTIME (DML-only) credentials.
     *
     * @param \App\Tenancy\Registry\TenantRecord $record Record.
     * @param \App\Tenancy\CredentialCipher $cipher Cipher.
     * @return \Closure(): \App\Tenancy\TenantDbCredentials
     */
    public static function credentialLoader(TenantRecord $record, CredentialCipher $cipher): Closure
    {
        return static fn(): TenantDbCredentials => new TenantDbCredentials(
            $record->dbHost,
            $record->dbPort,
            $record->dbName,
            $record->appUser,
            $cipher->decrypt($record->appPasswordEnc),
        );
    }

    /**
     * Migration (DDL) credentials; used only by `bin/cake tenant migrate`.
     *
     * @param \App\Tenancy\Registry\TenantRecord $record Record.
     * @param \App\Tenancy\CredentialCipher $cipher Cipher.
     * @return \App\Tenancy\TenantDbCredentials
     */
    public static function migratorCredentials(TenantRecord $record, CredentialCipher $cipher): TenantDbCredentials
    {
        return new TenantDbCredentials(
            $record->dbHost,
            $record->dbPort,
            $record->dbName,
            $record->migratorUser,
            $cipher->decrypt($record->migratorPasswordEnc),
        );
    }
}
