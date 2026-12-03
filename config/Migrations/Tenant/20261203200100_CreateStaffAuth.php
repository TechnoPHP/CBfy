<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Tenant DB (Phase 03): store-admin (staff) accounts, their single-use tokens and their
 * sessions. Fully separate from the customer tables (decision P3-D6).
 *
 * - staff_users.password_hash is NULL until the invitation is accepted (argon2id).
 * - staff_auth_tokens stores only SHA-256 hashes; raw tokens exist only in the email link.
 * - staff_sessions.id is the SHA-256 of the session cookie value, so a database read does not
 *   yield usable session ids. Rows exist only for signed-in users.
 */
class CreateStaffAuth extends BaseMigration
{
    public bool $autoId = false;

    /**
     * Change.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('staff_users', [
            'id' => false,
            'primary_key' => ['id'],
            'collation' => 'utf8mb4_0900_ai_ci',
            'comment' => 'Store admins (staff)',
        ])
            ->addColumn('id', 'biginteger', ['identity' => true, 'signed' => false, 'null' => false])
            ->addColumn('uuid', 'char', ['limit' => 36, 'null' => false])
            ->addColumn('email', 'string', ['limit' => 254, 'null' => false, 'comment' => 'lowercase'])
            ->addColumn('name', 'string', ['limit' => 120, 'null' => false])
            ->addColumn('password_hash', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('status', 'string', ['limit' => 20, 'null' => false, 'comment' => 'invited|active|disabled'])
            ->addColumn('role_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('last_login_at', 'datetime', ['null' => true])
            ->addColumn('password_changed_at', 'datetime', ['null' => true])
            ->addColumn('failed_logins', 'integer', ['signed' => false, 'null' => false, 'default' => 0])
            ->addColumn('locked_until', 'datetime', ['null' => true])
            ->addColumn('created', 'datetime', ['null' => false])
            ->addColumn('modified', 'datetime', ['null' => false])
            ->addIndex(['uuid'], ['unique' => true, 'name' => 'uq_staff_users_uuid'])
            ->addIndex(['email'], ['unique' => true, 'name' => 'uq_staff_users_email'])
            ->addIndex(['role_id'], ['name' => 'ix_staff_users_role_id'])
            ->addIndex(['status'], ['name' => 'ix_staff_users_status'])
            ->addForeignKey('role_id', 'roles', 'id', [
                'delete' => 'RESTRICT',
                'update' => 'RESTRICT',
                'constraint' => 'fk_staff_users_role_id',
            ])
            ->create();

        $this->table('staff_auth_tokens', [
            'id' => false,
            'primary_key' => ['id'],
            'collation' => 'utf8mb4_0900_ai_ci',
            'comment' => 'Single-use staff tokens (hash only)',
        ])
            ->addColumn('id', 'biginteger', ['identity' => true, 'signed' => false, 'null' => false])
            ->addColumn('staff_user_id', 'biginteger', ['signed' => false, 'null' => false])
            ->addColumn('purpose', 'string', ['limit' => 30, 'null' => false, 'comment' => 'invitation|password_reset'])
            ->addColumn('token_hash', 'char', ['limit' => 64, 'null' => false])
            ->addColumn('expires_at', 'datetime', ['null' => false])
            ->addColumn('used_at', 'datetime', ['null' => true])
            ->addColumn('created', 'datetime', ['null' => false])
            ->addIndex(['token_hash'], ['unique' => true, 'name' => 'uq_staff_auth_tokens_hash'])
            ->addIndex(['staff_user_id', 'purpose'], ['name' => 'ix_staff_auth_tokens_user_purpose'])
            ->addForeignKey('staff_user_id', 'staff_users', 'id', [
                'delete' => 'CASCADE',
                'update' => 'RESTRICT',
                'constraint' => 'fk_staff_auth_tokens_user',
            ])
            ->create();

        $this->table('staff_sessions', [
            'id' => false,
            'primary_key' => ['id'],
            'collation' => 'utf8mb4_0900_ai_ci',
            'comment' => 'Signed-in staff sessions (id = sha256 of cookie value)',
        ])
            ->addColumn('id', 'char', ['limit' => 64, 'null' => false])
            ->addColumn('staff_user_id', 'biginteger', ['signed' => false, 'null' => false])
            ->addColumn('tenant_uuid', 'string', ['limit' => 50, 'null' => false])
            ->addColumn('expires', 'integer', ['signed' => false, 'null' => false, 'comment' => 'idle expiry (unix)'])
            ->addColumn('absolute_expires', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('ip', 'string', ['limit' => 45, 'null' => true])
            ->addColumn('user_agent', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('created', 'datetime', ['null' => false])
            ->addColumn('modified', 'datetime', ['null' => false])
            ->addIndex(['staff_user_id'], ['name' => 'ix_staff_sessions_user'])
            ->addIndex(['expires'], ['name' => 'ix_staff_sessions_expires'])
            ->addForeignKey('staff_user_id', 'staff_users', 'id', [
                'delete' => 'CASCADE',
                'update' => 'RESTRICT',
                'constraint' => 'fk_staff_sessions_user',
            ])
            ->create();
    }
}
