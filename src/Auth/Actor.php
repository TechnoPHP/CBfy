<?php
declare(strict_types=1);

namespace App\Auth;

/**
 * Who performs an action: recorded in audit_events and used by the store-admin rules.
 *
 * - staff:    a signed-in store admin (ref = staff_users.id)
 * - customer: a signed-in customer (ref = customers.id)
 * - platform: the platform super admin acting through the signed internal API (ref = Onboarding
 *             user id from X-Platform-Actor; decision P3-D5, interim design P3-D7)
 * - system:   CLI / setup API with no person behind it
 * Anonymous requests (login, forgot password) use the realm's type with a null ref.
 */
final class Actor
{
    public const STAFF = 'staff';
    public const CUSTOMER = 'customer';
    public const PLATFORM = 'platform';
    public const SYSTEM = 'system';

    /**
     * @param string $type One of the constants.
     * @param string|null $ref Actor id (see class doc).
     * @param string|null $ip Client IP.
     * @param list<string> $permissions Staff permissions (staff actors only).
     * @param string|null $roleCode Staff role code (staff actors only).
     */
    private function __construct(
        public readonly string $type,
        public readonly ?string $ref,
        public readonly ?string $ip,
        public readonly array $permissions = [],
        public readonly ?string $roleCode = null,
    ) {
    }

    /**
     * @param int $staffUserId Staff user id.
     * @param string $roleCode Role code.
     * @param list<string> $permissions Permissions.
     * @param string|null $ip IP.
     * @return self
     */
    public static function staff(int $staffUserId, string $roleCode, array $permissions, ?string $ip): self
    {
        return new self(self::STAFF, (string)$staffUserId, $ip, $permissions, $roleCode);
    }

    /**
     * @param int $customerId Customer id.
     * @param string|null $ip IP.
     * @return self
     */
    public static function customer(int $customerId, ?string $ip): self
    {
        return new self(self::CUSTOMER, (string)$customerId, $ip);
    }

    /**
     * @param string $onboardingUserId Onboarding user id.
     * @param string|null $ip IP.
     * @return self
     */
    public static function platform(string $onboardingUserId, ?string $ip): self
    {
        return new self(self::PLATFORM, $onboardingUserId, $ip);
    }

    /**
     * @param \App\Auth\Realm $realm Realm of the anonymous request.
     * @param string|null $ip IP.
     * @return self
     */
    public static function anonymous(Realm $realm, ?string $ip): self
    {
        return new self($realm->value, null, $ip);
    }

    /**
     * @return self
     */
    public static function system(): self
    {
        return new self(self::SYSTEM, null, null);
    }

    /**
     * @return bool
     */
    public function isPlatform(): bool
    {
        return $this->type === self::PLATFORM;
    }

    /**
     * @return int|null Staff user id when the actor is a store admin.
     */
    public function staffUserId(): ?int
    {
        return $this->type === self::STAFF && $this->ref !== null ? (int)$this->ref : null;
    }

    /**
     * Store-admin management is allowed for the Super Admin role (staff.manage) and for the
     * platform super admin / system (decision P3-D5).
     *
     * @return bool
     */
    public function canManageStaff(): bool
    {
        return $this->type === self::PLATFORM
            || $this->type === self::SYSTEM
            || ($this->type === self::STAFF && in_array(Permission::STAFF_MANAGE, $this->permissions, true));
    }

    /**
     * Role management (Addendum A): staff with roles.manage (Super Admin only), the platform
     * super admin (decision P3-D11) and system.
     *
     * @return bool
     */
    public function canManageRoles(): bool
    {
        return $this->type === self::PLATFORM
            || $this->type === self::SYSTEM
            || ($this->type === self::STAFF && in_array(Permission::ROLES_MANAGE, $this->permissions, true));
    }

    /**
     * May grant (or take away) the Super Admin role: Super Admins, the platform super admin, system.
     *
     * @return bool
     */
    public function canGrantSuperAdmin(): bool
    {
        return $this->type === self::PLATFORM
            || $this->type === self::SYSTEM
            || ($this->type === self::STAFF && $this->roleCode === RoleCatalog::SUPER_ADMIN);
    }
}
