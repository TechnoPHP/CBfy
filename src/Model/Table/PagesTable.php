<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Tenant DB table `pages` (Phase 06): CMS pages: draft + lifecycle. Used through the App\Cms services.
 */
class PagesTable extends TenantAwareTable
{
    /**
     * @param array<string, mixed> $config Config.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('pages');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp');
    }
}
