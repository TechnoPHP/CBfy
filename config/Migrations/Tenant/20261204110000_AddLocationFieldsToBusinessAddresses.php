<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Tenant DB (Phase 05 Addendum A, decision P5-D10): business addresses become store LOCATIONS.
 *
 * - type gains "store" (shop / branch); existing values stay valid.
 * - email, map pin (latitude/longitude), weekly opening hours (JSON).
 * - show_in_footer / show_in_locator: what the storefront shows; pickup_available is stored now and
 *   used by checkout/shipping later (Phases 13/18, CR-02); is_active hides a location everywhere.
 * Existing rows: active, footer = the primary address only.
 */
class AddLocationFieldsToBusinessAddresses extends BaseMigration
{
    /**
     * Change.
     *
     * @return void
     */
    public function change(): void
    {
        // The type column is VARCHAR(20) already; the new value "store" needs no schema change
        // (allowed values are checked by App\Settings\AddressService::TYPES).
        $this->table('business_addresses')
            ->addColumn('email', 'string', ['limit' => 254, 'null' => true, 'after' => 'phone'])
            ->addColumn('latitude', 'decimal', ['precision' => 9, 'scale' => 6, 'null' => true, 'after' => 'email'])
            ->addColumn('longitude', 'decimal', ['precision' => 9, 'scale' => 6, 'null' => true, 'after' => 'latitude'])
            ->addColumn('opening_hours', 'json', ['null' => true, 'after' => 'longitude'])
            ->addColumn('show_in_footer', 'boolean', ['null' => false, 'default' => false, 'after' => 'is_primary'])
            ->addColumn('show_in_locator', 'boolean', [
                'null' => false,
                'default' => false,
                'after' => 'show_in_footer',
            ])
            ->addColumn('pickup_available', 'boolean', [
                'null' => false,
                'default' => false,
                'after' => 'show_in_locator',
            ])
            ->addColumn('is_active', 'boolean', ['null' => false, 'default' => true, 'after' => 'pickup_available'])
            ->update();

        if ($this->isMigratingUp()) {
            $this->execute('UPDATE business_addresses SET show_in_footer = is_primary');
        }
    }
}
