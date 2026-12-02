<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Health;

use App\Service\Health\DatabaseHealthCheck;
use Cake\Database\Connection;
use Cake\Database\Driver\Mysql;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use PDO;

/**
 * Integration: runs against the real test database.
 */
class DatabaseHealthCheckTest extends TestCase
{
    public function testOkAgainstTestConnection(): void
    {
        $connection = ConnectionManager::get('test');
        $this->assertInstanceOf(Connection::class, $connection);

        $result = (new DatabaseHealthCheck($connection))->check();

        $this->assertTrue($result->isOk());
        $this->assertSame('database', $result->name);
        $this->assertGreaterThanOrEqual(0, $result->durationMs);
    }

    public function testFailsCleanlyWithBadCredentialsAndDoesNotThrow(): void
    {
        $bad = new Connection([
            'driver' => Mysql::class,
            'host' => (string)env('DB_HOST', '127.0.0.1'),
            'port' => (string)env('DB_PORT', '3306'),
            'database' => 'ecommerce_core_test',
            'username' => 'no_such_user_' . bin2hex(random_bytes(3)),
            'password' => 'wrong',
            'flags' => [PDO::ATTR_TIMEOUT => 2],
        ]);

        $result = (new DatabaseHealthCheck($bad))->check();

        $this->assertFalse($result->isOk());
        $this->assertSame(['name' => 'database', 'status' => 'fail'], array_intersect_key(
            $result->toArray(),
            ['name' => 1, 'status' => 1],
        ));
    }
}
