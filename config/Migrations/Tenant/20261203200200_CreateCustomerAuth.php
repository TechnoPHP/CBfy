<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Tenant DB (Phase 03): customer accounts (authentication core only; Phase 10 adds profiles,
 * addresses and companies), their single-use tokens and their sessions. Fully separate from
 * the staff tables (decision P3-D6): the same email may exist in both as unrelated accounts.
 */
class CreateCustomerAuth extends BaseMigration
{
    public bool $autoId = false;

    /**
     * Change.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('customers', [
            'id' => false,
            'primary_key' => ['id'],
            'collation' => 'utf8mb4_0900_ai_ci',
            'comment' => 'Customer accounts (auth core)',
        ])
            ->addColumn('id', 'biginteger', ['identity' => true, 'signed' => false, 'null' => false])
            ->addColumn('uuid', 'char', ['limit' => 36, 'null' => false])
            ->addColumn('email', 'string', ['limit' => 254, 'null' => false, 'comment' => 'lowercase'])
            ->addColumn('first_name', 'string', ['limit' => 100, 'null' => false])
            ->addColumn('last_name', 'string', ['limit' => 100, 'null' => false, 'default' => ''])
            ->addColumn('password_hash', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('status', 'string', [
                'limit' => 30,
                'null' => false,
                'comment' => 'pending_verification|active|disabled',
            ])
            ->addColumn('email_verified_at', 'datetime', ['null' => true])
            ->addColumn('last_login_at', 'datetime', ['null' => true])
            ->addColumn('password_changed_at', 'datetime', ['null' => true])
            ->addColumn('failed_logins', 'integer', ['signed' => false, 'null' => false, 'default' => 0])
            ->addColumn('locked_until', 'datetime', ['null' => true])
            ->addColumn('created', 'datetime', ['null' => false])
            ->addColumn('modified', 'datetime', ['null' => false])
            ->addIndex(['uuid'], ['unique' => true, 'name' => 'uq_customers_uuid'])
            ->addIndex(['email'], ['unique' => true, 'name' => 'uq_customers_email'])
            ->addIndex(['status'], ['name' => 'ix_customers_status'])
            ->create();

        $this->table('customer_auth_tokens', [
            'id' => false,
            'primary_key' => ['id'],
            'collation' => 'utf8mb4_0900_ai_ci',
            'comment' => 'Single-use customer tokens (hash only)',
        ])
            ->addColumn('id', 'biginteger', ['identity' => true, 'signed' => false, 'null' => false])
            ->addColumn('customer_id', 'biginteger', ['signed' => false, 'null' => false])
            ->addColumn('purpose', 'string', [
                'limit' => 30,
                'null' => false,
                'comment' => 'password_reset|email_verification',
            ])
            ->addColumn('token_hash', 'char', ['limit' => 64, 'null' => false])
            ->addColumn('expires_at', 'datetime', ['null' => false])
            ->addColumn('used_at', 'datetime', ['null' => true])
            ->addColumn('created', 'datetime', ['null' => false])
            ->addIndex(['token_hash'], ['unique' => true, 'name' => 'uq_customer_auth_tokens_hash'])
            ->addIndex(['customer_id', 'purpose'], ['name' => 'ix_customer_auth_tokens_user_purpose'])
            ->addForeignKey('customer_id', 'customers', 'id', [
                'delete' => 'CASCADE',
                'update' => 'RESTRICT',
                'constraint' => 'fk_customer_auth_tokens_customer',
            ])
            ->create();

        $this->table('customer_sessions', [
            'id' => false,
            'primary_key' => ['id'],
            'collation' => 'utf8mb4_0900_ai_ci',
            'comment' => 'Signed-in customer sessions (id = sha256 of cookie value)',
        ])
            ->addColumn('id', 'char', ['limit' => 64, 'null' => false])
            ->addColumn('customer_id', 'biginteger', ['signed' => false, 'null' => false])
            ->addColumn('tenant_uuid', 'string', ['limit' => 50, 'null' => false])
            ->addColumn('expires', 'integer', ['signed' => false, 'null' => false, 'comment' => 'idle expiry (unix)'])
            ->addColumn('absolute_expires', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('ip', 'string', ['limit' => 45, 'null' => true])
            ->addColumn('user_agent', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('created', 'datetime', ['null' => false])
            ->addColumn('modified', 'datetime', ['null' => false])
            ->addIndex(['customer_id'], ['name' => 'ix_customer_sessions_customer'])
            ->addIndex(['expires'], ['name' => 'ix_customer_sessions_expires'])
            ->addForeignKey('customer_id', 'customers', 'id', [
                'delete' => 'CASCADE',
                'update' => 'RESTRICT',
                'constraint' => 'fk_customer_sessions_customer',
            ])
            ->create();
    }
}
