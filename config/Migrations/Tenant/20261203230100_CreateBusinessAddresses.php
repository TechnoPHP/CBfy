<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Tenant DB (Phase 04): the store's business addresses (registered office, warehouse, pick-up,
 * other). Exactly one is primary while any exist (kept by App\Settings\AddressService).
 */
class CreateBusinessAddresses extends BaseMigration
{
    public bool $autoId = false;

    /**
     * Change.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('business_addresses', [
            'id' => false,
            'primary_key' => ['id'],
            'collation' => 'utf8mb4_0900_ai_ci',
            'comment' => 'Store business addresses',
        ])
            ->addColumn('id', 'integer', ['identity' => true, 'signed' => false, 'null' => false])
            ->addColumn('label', 'string', ['limit' => 100, 'null' => false])
            ->addColumn('type', 'string', [
                'limit' => 20,
                'null' => false,
                'comment' => 'registered|warehouse|pickup|other',
            ])
            ->addColumn('line1', 'string', ['limit' => 200, 'null' => false])
            ->addColumn('line2', 'string', ['limit' => 200, 'null' => true])
            ->addColumn('city', 'string', ['limit' => 100, 'null' => false])
            ->addColumn('region', 'string', ['limit' => 100, 'null' => true])
            ->addColumn('postal_code', 'string', ['limit' => 20, 'null' => true])
            ->addColumn('country_code', 'char', ['limit' => 2, 'null' => false, 'comment' => 'ISO 3166-1 alpha-2'])
            ->addColumn('phone', 'string', ['limit' => 30, 'null' => true])
            ->addColumn('is_primary', 'boolean', ['null' => false, 'default' => false])
            ->addColumn('created', 'datetime', ['null' => false])
            ->addColumn('modified', 'datetime', ['null' => false])
            ->addIndex(['is_primary'], ['name' => 'ix_business_addresses_primary'])
            ->create();
    }
}
