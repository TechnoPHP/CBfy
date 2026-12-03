<?php
declare(strict_types=1);

namespace App\Test\Fixture;

use Cake\TestSuite\Fixture\TestFixture;

/**
 * Empty fixture: the schema comes from config/Migrations; tests insert their own rows.
 * Listing it in $fixtures makes the table be truncated between tests.
 */
class TenantDomainsFixture extends TestFixture
{
    public string $table = 'tenant_domains';

    /**
     * @var array<array<string, mixed>>
     */
    public array $records = [];
}
