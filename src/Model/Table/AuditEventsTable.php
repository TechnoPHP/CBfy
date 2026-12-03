<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Tenant DB table `audit_events` (Phase 03). Audit trail (append-only). Written through App\Service\Auth\AuditLogger.
 */
class AuditEventsTable extends TenantAwareTable
{
    /**
     * @param array<string, mixed> $config Config.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('audit_events');
        $this->setPrimaryKey('id');
    }
}
