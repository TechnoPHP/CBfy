<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Tenant DB table `newsletter_subscribers` (Phase 06): newsletter sign-ups. Used through the App\Cms services.
 */
class NewsletterSubscribersTable extends TenantAwareTable
{
    /**
     * @param array<string, mixed> $config Config.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('newsletter_subscribers');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp');
    }
}
