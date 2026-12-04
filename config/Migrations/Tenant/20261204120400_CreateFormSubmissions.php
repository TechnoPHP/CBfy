<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Tenant DB (Phase 06, P6-D2): storefront form submissions.
 *
 * - `contact_messages`: contact-form messages (also emailed to the store).
 * - `newsletter_subscribers`: sign-ups with the consent text and time (single opt-in, P6-D13).
 * Visitor IPs are stored only as a keyed hash.
 */
class CreateFormSubmissions extends BaseMigration
{
    public bool $autoId = false;

    /**
     * Change.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('contact_messages', [
            'id' => false,
            'primary_key' => ['id'],
            'collation' => 'utf8mb4_0900_ai_ci',
            'comment' => 'Contact-form messages',
        ])
            ->addColumn('id', 'integer', ['identity' => true, 'signed' => false, 'null' => false])
            ->addColumn('uuid', 'char', ['limit' => 36, 'null' => false])
            ->addColumn('page_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('name', 'string', ['limit' => 100, 'null' => false])
            ->addColumn('email', 'string', ['limit' => 254, 'null' => false])
            ->addColumn('phone', 'string', ['limit' => 40, 'null' => true])
            ->addColumn('message', 'text', ['null' => false])
            ->addColumn('status', 'string', [
                'limit' => 10,
                'null' => false,
                'default' => 'new',
                'comment' => 'new|read|archived',
            ])
            ->addColumn('ip_hash', 'char', ['limit' => 64, 'null' => true])
            ->addColumn('created', 'datetime', ['null' => false])
            ->addColumn('modified', 'datetime', ['null' => false])
            ->addIndex(['uuid'], ['unique' => true, 'name' => 'uq_contact_messages_uuid'])
            ->addIndex(['status', 'created'], ['name' => 'ix_contact_messages_status'])
            ->create();

        $this->table('newsletter_subscribers', [
            'id' => false,
            'primary_key' => ['id'],
            'collation' => 'utf8mb4_0900_ai_ci',
            'comment' => 'Newsletter sign-ups',
        ])
            ->addColumn('id', 'integer', ['identity' => true, 'signed' => false, 'null' => false])
            ->addColumn('uuid', 'char', ['limit' => 36, 'null' => false])
            ->addColumn('email', 'string', ['limit' => 254, 'null' => false])
            ->addColumn('name', 'string', ['limit' => 100, 'null' => true])
            ->addColumn('status', 'string', [
                'limit' => 15,
                'null' => false,
                'default' => 'subscribed',
                'comment' => 'subscribed|unsubscribed',
            ])
            ->addColumn('consent_text', 'string', ['limit' => 500, 'null' => false])
            ->addColumn('consented_at', 'datetime', ['null' => false])
            ->addColumn('source_page_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('ip_hash', 'char', ['limit' => 64, 'null' => true])
            ->addColumn('unsubscribed_at', 'datetime', ['null' => true])
            ->addColumn('created', 'datetime', ['null' => false])
            ->addColumn('modified', 'datetime', ['null' => false])
            ->addIndex(['uuid'], ['unique' => true, 'name' => 'uq_newsletter_subscribers_uuid'])
            ->addIndex(['email'], ['unique' => true, 'name' => 'uq_newsletter_subscribers_email'])
            ->addIndex(['status', 'created'], ['name' => 'ix_newsletter_subscribers_status'])
            ->create();
    }
}
