<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Tenant DB (Phase 03 Addendum A, decision P3-D9): roles are managed per store by the Super
 * Admin. `is_customized` marks a system role whose permissions the store changed; RoleCatalog::sync()
 * then leaves its permissions alone (until "reset to defaults").
 */
class AddRoleCustomization extends BaseMigration
{
    /**
     * Change.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('roles')
            ->addColumn('is_customized', 'boolean', [
                'null' => false,
                'default' => false,
                'after' => 'is_system',
                'comment' => 'system role with store-changed permissions',
            ])
            ->addIndex(['name'], ['unique' => true, 'name' => 'uq_roles_name'])
            ->update();
    }
}
