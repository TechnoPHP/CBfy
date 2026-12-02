<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Core DB: idempotency records for PLATFORM-LEVEL retryable operations
 * (e.g. server-to-server calls from the SaaS Onboarding app, internal jobs).
 *
 * NOT for tenant business operations (orders, payments, webhooks per store):
 * those belong in each tenant database (master requirements §4).
 *
 * - (scope, idempotency_key) is unique: the same key may be reused across scopes.
 * - request_hash detects a key replayed with a different payload (reject, do not replay).
 * - locked_until is a processing lease so a crashed worker doesn't block a key forever.
 * - response_body must contain only data that is safe to return again; no secrets.
 * - expires_at drives cleanup (job added when the first consumer is built).
 */
class CreateIdempotencyKeys extends BaseMigration
{
    public bool $autoId = false;

    /**
     * Change.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('idempotency_keys', [
            'id' => false,
            'primary_key' => ['id'],
            'collation' => 'utf8mb4_0900_ai_ci',
            'comment' => 'Platform-level idempotency records (no tenant business data)',
        ])
            ->addColumn('id', 'biginteger', ['identity' => true, 'signed' => false, 'null' => false])
            ->addColumn('scope', 'string', ['limit' => 64, 'null' => false])
            ->addColumn('idempotency_key', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('request_hash', 'char', [
                'limit' => 64,
                'null' => false,
                'comment' => 'SHA-256 hex of canonical request',
            ])
            ->addColumn('status', 'string', [
                'limit' => 16,
                'null' => false,
                'default' => 'processing',
                'comment' => 'processing|completed|failed',
            ])
            ->addColumn('response_status', 'smallinteger', ['signed' => false, 'null' => true, 'default' => null])
            ->addColumn('response_body', 'json', ['null' => true, 'default' => null])
            ->addColumn('locked_until', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('expires_at', 'datetime', ['null' => false])
            ->addColumn('created', 'datetime', ['null' => false])
            ->addColumn('modified', 'datetime', ['null' => false])
            ->addIndex(['scope', 'idempotency_key'], ['unique' => true, 'name' => 'uq_idempotency_keys_scope_key'])
            ->addIndex(['expires_at'], ['name' => 'ix_idempotency_keys_expires_at'])
            ->create();
    }
}
