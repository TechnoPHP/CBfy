<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Tenant DB table `staff_auth_tokens` (Phase 03). Single-use staff tokens (hashes only). Used through App\Service\Auth\TokenService.
 */
class StaffAuthTokensTable extends TenantAwareTable
{
    /**
     * @param array<string, mixed> $config Config.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('staff_auth_tokens');
        $this->setPrimaryKey('id');
        $this->belongsTo('StaffUsers', ['foreignKey' => 'staff_user_id', 'joinType' => 'INNER']);
    }
}
