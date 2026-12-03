<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Tenant DB table `customer_auth_tokens` (Phase 03). Single-use customer tokens (hashes only). Used through App\Service\Auth\TokenService.
 */
class CustomerAuthTokensTable extends TenantAwareTable
{
    /**
     * @param array<string, mixed> $config Config.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('customer_auth_tokens');
        $this->setPrimaryKey('id');
        $this->belongsTo('Customers', ['foreignKey' => 'customer_id', 'joinType' => 'INNER']);
    }
}
