<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Tenant DB table `media_usages` (Phase 06): which page drafts/versions use which media. Used through the App\Cms services.
 */
class MediaUsagesTable extends TenantAwareTable
{
    /**
     * @param array<string, mixed> $config Config.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('media_usages');
        $this->setPrimaryKey(['media_id', 'owner_type', 'owner_id']);
    }
}
