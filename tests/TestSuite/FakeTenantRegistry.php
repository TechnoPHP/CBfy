<?php
declare(strict_types=1);

namespace App\Test\TestSuite;

use App\Tenancy\Exception\RegistryUnavailableException;
use App\Tenancy\Registry\TenantRecord;
use App\Tenancy\Registry\TenantRegistryInterface;

/**
 * In-memory registry that can simulate an outage.
 */
class FakeTenantRegistry implements TenantRegistryInterface
{
    /**
     * @var array<string, \App\Tenancy\Registry\TenantRecord>
     */
    public array $records = [];

    public bool $down = false;

    public int $calls = 0;

    public function findByHost(string $host): ?TenantRecord
    {
        $this->calls++;
        if ($this->down) {
            throw new RegistryUnavailableException('down');
        }

        return $this->records[$host] ?? null;
    }

    public function findByUuid(string $uuid): ?TenantRecord
    {
        $this->calls++;
        if ($this->down) {
            throw new RegistryUnavailableException('down');
        }
        foreach ($this->records as $r) {
            if ($r->uuid === $uuid) {
                return $r;
            }
        }

        return null;
    }
}
