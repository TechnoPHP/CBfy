<?php
declare(strict_types=1);

namespace App\Test\TestCase\Migrations;

use Cake\Database\Connection;
use Cake\Database\Exception\QueryException;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;

/**
 * Verifies the schema produced by config/Migrations on the test database
 * (tests/bootstrap.php builds it with Migrations\TestSuite\Migrator).
 */
class IdempotencyKeysSchemaTest extends TestCase
{
    private Connection $db;

    protected function setUp(): void
    {
        parent::setUp();
        $db = ConnectionManager::get('test');
        assert($db instanceof Connection);
        $this->db = $db;
        $this->db->execute('DELETE FROM idempotency_keys');
    }

    protected function tearDown(): void
    {
        $this->db->execute('DELETE FROM idempotency_keys');
        parent::tearDown();
    }

    private function insert(string $scope, string $key): void
    {
        $this->db->insert('idempotency_keys', [
            'scope' => $scope,
            'idempotency_key' => $key,
            'request_hash' => hash('sha256', $scope . $key),
            'expires_at' => '2030-01-01 00:00:00',
            'created' => '2026-12-02 00:00:00',
            'modified' => '2026-12-02 00:00:00',
        ]);
    }

    public function testExpectedColumnsAndIndexes(): void
    {
        $schema = $this->db->getSchemaCollection()->describe('idempotency_keys');

        foreach (
            [
                'id', 'scope', 'idempotency_key', 'request_hash', 'status', 'response_status',
                'response_body', 'locked_until', 'expires_at', 'created', 'modified',
            ] as $column
        ) {
            $this->assertTrue($schema->hasColumn($column), "missing column {$column}");
        }
        $this->assertSame(['id'], $schema->getPrimaryKey());
        $this->assertContains('uq_idempotency_keys_scope_key', $schema->constraints());
        $this->assertContains('ix_idempotency_keys_expires_at', $schema->indexes());
        $this->assertSame('processing', $schema->getColumn('status')['default'] ?? null);
    }

    public function testSameKeyAllowedInDifferentScopes(): void
    {
        $this->insert('scope.a', 'key-1');
        $this->insert('scope.b', 'key-1');

        $count = $this->db->execute('SELECT COUNT(*) FROM idempotency_keys')->fetchColumn(0);
        $this->assertSame(2, (int)$count);
    }

    public function testDuplicateKeyInSameScopeIsRejected(): void
    {
        $this->insert('scope.a', 'key-1');

        $this->expectException(QueryException::class);
        $this->insert('scope.a', 'key-1');
    }
}
