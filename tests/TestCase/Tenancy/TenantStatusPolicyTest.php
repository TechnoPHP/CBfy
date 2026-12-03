<?php
declare(strict_types=1);

namespace App\Test\TestCase\Tenancy;

use App\Error\ErrorCode;
use App\Tenancy\TenantStatus;
use App\Tenancy\TenantStatusPolicy;
use Cake\TestSuite\TestCase;

class TenantStatusPolicyTest extends TestCase
{
    public function testPolicyTable(): void
    {
        $this->assertNull(TenantStatusPolicy::rejectionFor(TenantStatus::Active));

        $expected = [
            [TenantStatus::Provisioning, ErrorCode::TENANT_UNAVAILABLE, 503, 'setting_up'],
            [TenantStatus::Error, ErrorCode::TENANT_UNAVAILABLE, 503, 'unavailable'],
            [TenantStatus::Suspended, ErrorCode::TENANT_SUSPENDED, 503, 'unavailable'],
            [TenantStatus::Terminated, ErrorCode::TENANT_NOT_FOUND, 404, 'not_found'],
        ];
        foreach ($expected as [$status, $code, $http, $template]) {
            $e = TenantStatusPolicy::rejectionFor($status, 'Shop');
            $this->assertNotNull($e, $status->value);
            $this->assertSame($code, $e->getErrorCode(), $status->value);
            $this->assertSame($http, $e->getCode(), $status->value);
            $this->assertSame($template, $e->template(), $status->value);
        }
    }

    public function testTerminatedDoesNotRevealStoreName(): void
    {
        $e = TenantStatusPolicy::rejectionFor(TenantStatus::Terminated, 'Secret Shop');
        $this->assertNotNull($e);
        $this->assertNull($e->storeName());
    }

    public function testOnlyActiveIsServable(): void
    {
        foreach (TenantStatus::cases() as $s) {
            $this->assertSame($s === TenantStatus::Active, $s->isServable());
        }
    }
}
