<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Tenant DB (Phase 03): store-admin roles and their permissions.
 *
 * Permissions are defined in code (App\Auth\Permission); system roles and their permission
 * rows are upserted from App\Auth\RoleCatalog after every tenant migration run. `scope` is
 * `store` now; `dealer` is reserved for Phase 10 (dealer company users).
 */
class CreateRoles extends BaseMigration
{
    public bool $autoId = false;

    /**
     * Change.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('roles', [
            'id' => false,
            'primary_key' => ['id'],
            'collation' => 'utf8mb4_0900_ai_ci',
            'comment' => 'Store-admin roles (system roles synced from code)',
        ])
            ->addColumn('id', 'integer', ['identity' => true, 'signed' => false, 'null' => false])
            ->addColumn('code', 'string', ['limit' => 50, 'null' => false])
            ->addColumn('name', 'string', ['limit' => 100, 'null' => false])
            ->addColumn('description', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('scope', 'string', ['limit' => 20, 'null' => false, 'default' => 'store'])
            ->addColumn('is_system', 'boolean', ['null' => false, 'default' => true])
            ->addColumn('sort_order', 'integer', ['null' => false, 'default' => 0])
            ->addColumn('created', 'datetime', ['null' => false])
            ->addColumn('modified', 'datetime', ['null' => false])
            ->addIndex(['code'], ['unique' => true, 'name' => 'uq_roles_code'])
            ->create();

        $this->table('role_permissions', [
            'id' => false,
            'primary_key' => ['role_id', 'permission'],
            'collation' => 'utf8mb4_0900_ai_ci',
            'comment' => 'Permission codes granted to a role',
        ])
            ->addColumn('role_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('permission', 'string', ['limit' => 100, 'null' => false])
            ->addForeignKey('role_id', 'roles', 'id', [
                'delete' => 'CASCADE',
                'update' => 'RESTRICT',
                'constraint' => 'fk_role_permissions_role_id',
            ])
            ->create();
    }
}
