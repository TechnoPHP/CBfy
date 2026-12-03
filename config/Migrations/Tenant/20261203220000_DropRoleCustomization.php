<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Tenant DB (Phase 03 Addendum B, decision P3-D12): only Super Admin is built in, so there is no
 * "customized built-in role" any more. Removes `roles.is_customized` (added by Addendum A).
 * The unique role name index stays. Former built-in roles are cleaned up by RoleCatalog::sync()
 * (decision P3-D13), which runs after this migration.
 */
class DropRoleCustomization extends BaseMigration
{
    /**
     * Up.
     *
     * @return void
     */
    public function up(): void
    {
        $this->table('roles')->removeColumn('is_customized')->update();
    }

    /**
     * Down.
     *
     * @return void
     */
    public function down(): void
    {
        $this->table('roles')
            ->addColumn('is_customized', 'boolean', ['null' => false, 'default' => false, 'after' => 'is_system'])
            ->update();
    }
}
