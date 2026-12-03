<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;

/**
 * Core DB table `tenant_domains` (host -> tenant mapping, Phase 02).
 *
 * Reads/writes for this table go through App\Tenancy\Registry\TenantRegistryWriter and DatabaseTenantRegistry; this class exists so the
 * ORM (and test fixtures) can describe the table without fallback Table classes.
 */
class TenantDomainsTable extends Table
{
    /**
     * @param array<string, mixed> $config Config.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('tenant_domains');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp');
        $this->belongsTo('Tenants', ['foreignKey' => 'tenant_id', 'joinType' => 'INNER']);
    }
}
