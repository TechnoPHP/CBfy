<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Tenant DB table `contact_messages` (Phase 06): contact-form messages. Used through the App\Cms services.
 */
class ContactMessagesTable extends TenantAwareTable
{
    /**
     * @param array<string, mixed> $config Config.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('contact_messages');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp');
    }
}
