<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Tenancy\TenantConnectionManager;
use Cake\Database\Connection;
use Cake\ORM\Table;

/**
 * Base class for every table that lives in a TENANT database (from Phase 04 on).
 *
 * The connection always comes from TenantConnectionManager, i.e. the verified connection of
 * the tenant active for this request/job. Without an active tenant, using the table throws
 * (404 TenantRequiredException) instead of silently falling back to the core DB.
 *
 * @extends \Cake\ORM\Table<array{}>
 */
abstract class TenantAwareTable extends Table
{
    /**
     * @return string
     */
    public static function defaultConnectionName(): string
    {
        // The `tenant` connection is registered lazily on first use; the Table locator looks it
        // up by name before the table exists, so open (and verify) it here. Throws without a tenant.
        TenantConnectionManager::connection();

        return TenantConnectionManager::CONNECTION;
    }

    /**
     * @return \Cake\Database\Connection
     */
    public function getConnection(): Connection
    {
        return TenantConnectionManager::connection();
    }
}
