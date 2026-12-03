<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Tenant DB (Phase 03): audit trail of security-relevant and privileged actions.
 *
 * actor_type: staff | customer | platform (Onboarding super admin, actor_ref = Onboarding user
 * id) | system. metadata never holds passwords, tokens or other secrets. Append-only by
 * convention: the application never updates or deletes rows.
 */
class CreateAuditEvents extends BaseMigration
{
    public bool $autoId = false;

    /**
     * Change.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('audit_events', [
            'id' => false,
            'primary_key' => ['id'],
            'collation' => 'utf8mb4_0900_ai_ci',
            'comment' => 'Audit trail (append-only)',
        ])
            ->addColumn('id', 'biginteger', ['identity' => true, 'signed' => false, 'null' => false])
            ->addColumn('occurred_at', 'datetime', ['null' => false])
            ->addColumn('actor_type', 'string', ['limit' => 20, 'null' => false])
            ->addColumn('actor_ref', 'string', ['limit' => 64, 'null' => true])
            ->addColumn('action', 'string', ['limit' => 64, 'null' => false])
            ->addColumn('target_type', 'string', ['limit' => 40, 'null' => true])
            ->addColumn('target_id', 'string', ['limit' => 64, 'null' => true])
            ->addColumn('ip', 'string', ['limit' => 45, 'null' => true])
            ->addColumn('request_id', 'string', ['limit' => 64, 'null' => true])
            ->addColumn('metadata', 'json', ['null' => true])
            ->addIndex(['action', 'occurred_at'], ['name' => 'ix_audit_events_action_time'])
            ->addIndex(['occurred_at'], ['name' => 'ix_audit_events_time'])
            ->addIndex(['actor_type', 'actor_ref'], ['name' => 'ix_audit_events_actor'])
            ->create();
    }
}
