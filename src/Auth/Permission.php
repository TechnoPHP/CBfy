<?php
declare(strict_types=1);

namespace App\Auth;

/**
 * Store-admin permission codes (defined in code, not in the database).
 *
 * Roles are data (managed per store by the Super Admin, Phase 03 Addendum A); permissions are
 * code. Later phases add their own codes to catalog() (catalog.*, orders.*, ...) and grant them
 * to the system roles in RoleCatalog; they then appear in the role editor automatically.
 * Never rename a code: role_permissions rows and the admin SPA refer to them.
 *
 * Decision P3-D5 / P3-D10: the codes in RESERVED (everything about store-admin accounts, roles and
 * the audit log) belong ONLY to the Super Admin (Owner) role. RoleCatalog and RoleService refuse
 * to grant them to any other role, and tests enforce it.
 */
final class Permission
{
    /** See store admins. */
    public const STAFF_VIEW = 'staff.view';
    /** Invite store admins, change their role, disable/enable them, resend invitations. */
    public const STAFF_MANAGE = 'staff.manage';
    /** See roles and their permissions. */
    public const ROLES_VIEW = 'roles.view';
    /** Create, edit, delete and reset roles (Addendum A). */
    public const ROLES_MANAGE = 'roles.manage';
    /** Read the audit log. */
    public const AUDIT_VIEW = 'audit.view';
    /** Own account: profile, change own password. Every active staff user has it. */
    public const ACCOUNT_SELF = 'account.self';
    /** Phase 04: see store settings (profile, addresses, regional, storefront status, history). */
    public const SETTINGS_VIEW = 'settings.view';
    /** Phase 04: change store settings. */
    public const SETTINGS_MANAGE = 'settings.manage';
    /** Phase 04: see integrations and their safe status (never secrets). */
    public const INTEGRATIONS_VIEW = 'integrations.view';
    /** Phase 04: change integrations, replace/remove credentials, run connection tests. */
    public const INTEGRATIONS_MANAGE = 'integrations.manage';
    /** Phase 05: see layouts, themes, the draft design and history; preview drafts and old versions. */
    public const DESIGN_VIEW = 'design.view';
    /** Phase 05: change the draft design, store themes and logo/favicon. */
    public const DESIGN_MANAGE = 'design.manage';
    /** Phase 05: publish the draft design (switch layout/theme) and roll back. */
    public const DESIGN_PUBLISH = 'design.publish';

    /**
     * Route marker: any signed-in staff user (no specific permission).
     */
    public const AUTHENTICATED = 'authenticated';
    /**
     * Route marker: no session needed (login, forgot/reset password, accept invitation).
     */
    public const PUBLIC = 'public';

    public const RESERVED = [
        self::STAFF_VIEW,
        self::STAFF_MANAGE,
        self::ROLES_VIEW,
        self::ROLES_MANAGE,
        self::AUDIT_VIEW,
    ];

    /**
     * Every permission with what the role editor shows for it.
     *
     * @return array<string, array{label: string, group: string, description: string}>
     */
    public static function catalog(): array
    {
        return [
            self::ACCOUNT_SELF => [
                'label' => 'Own account',
                'group' => 'Account',
                'description' => 'Sign in, see their own profile and change their own password.',
            ],
            self::SETTINGS_VIEW => [
                'label' => 'View store settings',
                'group' => 'Store settings',
                'description' => 'See the store profile, addresses, regional settings, storefront status and history.',
            ],
            self::SETTINGS_MANAGE => [
                'label' => 'Manage store settings',
                'group' => 'Store settings',
                'description' => 'Change the store profile, addresses, regional settings and storefront status.',
            ],
            self::INTEGRATIONS_VIEW => [
                'label' => 'View integrations',
                'group' => 'Integrations',
                'description' => 'See media storage, email, maps and analytics settings (never passwords).',
            ],
            self::INTEGRATIONS_MANAGE => [
                'label' => 'Manage integrations',
                'group' => 'Integrations',
                'description' => 'Change integrations, replace or remove credentials and run connection tests.',
            ],
            self::DESIGN_VIEW => [
                'label' => 'View store design',
                'group' => 'Store design',
                'description' => 'See layouts, themes, the draft design and history; preview them on the storefront.',
            ],
            self::DESIGN_MANAGE => [
                'label' => 'Edit store design',
                'group' => 'Store design',
                'description' => 'Change the draft layout, its settings and colors; manage themes, logo and favicon.',
            ],
            self::DESIGN_PUBLISH => [
                'label' => 'Publish store design',
                'group' => 'Store design',
                'description' => 'Publish the draft design to the live storefront and roll back to earlier versions.',
            ],
            self::STAFF_VIEW => [
                'label' => 'View store admins',
                'group' => 'Store administration',
                'description' => 'See the list of store admins.',
            ],
            self::STAFF_MANAGE => [
                'label' => 'Manage store admins',
                'group' => 'Store administration',
                'description' => 'Invite store admins, change their role, disable or enable them.',
            ],
            self::ROLES_VIEW => [
                'label' => 'View roles',
                'group' => 'Store administration',
                'description' => 'See roles and their permissions.',
            ],
            self::ROLES_MANAGE => [
                'label' => 'Manage roles',
                'group' => 'Store administration',
                'description' => 'Create, change, reset and delete roles.',
            ],
            self::AUDIT_VIEW => [
                'label' => 'View audit log',
                'group' => 'Store administration',
                'description' => 'Read the log of sign-ins and administrative changes.',
            ],
        ];
    }

    /**
     * @return list<string> Every permission code.
     */
    public static function all(): array
    {
        return array_keys(self::catalog());
    }

    /**
     * @param string $code Code.
     * @return bool
     */
    public static function isReserved(string $code): bool
    {
        return in_array($code, self::RESERVED, true);
    }
}
