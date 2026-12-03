<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;

/**
 * Core DB table `tenants` (tenant registry, Phase 02).
 *
 * Reads/writes for this table go through App\Tenancy\Registry\TenantRegistryWriter and DatabaseTenantRegistry; this class exists so the
 * ORM (and test fixtures) can describe the table without fallback Table classes.
 */
class TenantsTable extends Table
{
    /**
     * @param array<string, mixed> $config Config.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('tenants');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp');
        $this->hasMany('TenantDomains', ['foreignKey' => 'tenant_id', 'dependent' => false]);
    }
}
