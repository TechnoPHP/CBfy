<?php
declare(strict_types=1);

namespace App\Tenancy;

/**
 * Normalised tenant lifecycle status (docs/REGISTRY_CONTRACT.md).
 *
 * The Onboarding app sends one of these values explicitly; ecommerce never interprets
 * Onboarding's internal numeric codes.
 */
enum TenantStatus: string
{
    case Provisioning = 'provisioning';
    case Active = 'active';
    case Suspended = 'suspended';
    case Terminated = 'terminated';
    case Error = 'error';

    /**
     * Only active tenants are served and may open a tenant DB connection.
     *
     * @return bool
     */
    public function isServable(): bool
    {
        return $this === self::Active;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn(self $s): string => $s->value, self::cases());
    }
}
