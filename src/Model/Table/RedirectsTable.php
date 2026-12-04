<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Tenant DB table `redirects` (Phase 06): storefront URL redirects. Used through the App\Cms services.
 */
class RedirectsTable extends TenantAwareTable
{
    /**
     * @param array<string, mixed> $config Config.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('redirects');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp');
    }
}
