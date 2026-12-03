<?php
declare(strict_types=1);

namespace App\Test\Fixture;

use Cake\TestSuite\Fixture\TestFixture;

/**
 * Empty fixture: the schema comes from config/Migrations; tests insert their own rows.
 * Listing it in $fixtures makes the table be truncated between tests.
 */
class IdempotencyKeysFixture extends TestFixture
{
    public string $table = 'idempotency_keys';

    /**
     * @var array<array<string, mixed>>
     */
    public array $records = [];
}
