<?php
declare(strict_types=1);

namespace App\Settings;

use App\Auth\Permission;
use App\Auth\RoleCatalog;
use App\Settings\Integration\IntegrationCatalog;
use App\Tenancy\TenantContextHolder;
use Cake\ORM\TableRegistry;

/**
 * Admin dashboard data (Phase 04): store summary and a setup checklist. Each checklist item is
 * included only when the signed-in admin has the permission to see (and fix) that area.
 */
final class DashboardService
{
    /**
     * @param \App\Settings\SettingsService $settings Settings.
     */
    public function __construct(private readonly SettingsService $settings)
    {
    }

    /**
     * @param list<string> $permissions The signed-in admin's permissions.
     * @return array<string, mixed>
     */
    public function summary(array $permissions): array
    {
        $tenant = TenantContextHolder::require();
        $settings = $this->settings->all();
        $locator = TableRegistry::getTableLocator();
        $can = fn(string $permission): bool => in_array($permission, $permissions, true);

        $checklist = [];
        if ($can(Permission::SETTINGS_VIEW)) {
            $general = $settings['general'];
            $checklist[] = [
                'key' => 'profile',
                'label' => 'Add your business name and contact email',
                'done' => $general['business_name'] !== '' && $general['contact_email'] !== '',
                'link' => '/settings/general',
            ];
            $checklist[] = [
                'key' => 'address',
                'label' => 'Add your store locations',
                'done' => $locator->get('BusinessAddresses')->find()->count() > 0,
                'link' => '/settings/locations',
            ];
        }
        if ($can(Permission::INTEGRATIONS_VIEW)) {
            $smtp = $locator->get('IntegrationConfigurations')->find()
                ->where(['integration_code' => IntegrationCatalog::SMTP])
                ->first();
            $checklist[] = [
                'key' => 'email',
                'label' => 'Set up and test your store email (SMTP)',
                'done' => $smtp !== null && $smtp->get('enabled') && $smtp->get('last_test_status') === 'ok',
                'link' => '/settings/integrations/smtp',
            ];
        }
        if ($can(Permission::DESIGN_VIEW)) {
            $checklist[] = [
                'key' => 'design',
                'label' => 'Choose a layout and theme and publish your store design',
                'done' => $locator->get('DesignPublications')->find()->count() > 0,
                'link' => '/design',
            ];
        }
        if ($can(Permission::PAGES_VIEW)) {
            // Phase 06: the builder home page and the main menu.
            $home = $locator->get('Pages')->find()->select(['id'])->where(['is_home' => true])->first();
            $checklist[] = [
                'key' => 'home_page',
                'label' => 'Build and publish your home page',
                'done' => $home !== null && $locator->get('PageVersions')->find()
                    ->where(['page_id' => $home->get('id'), 'source !=' => 'unpublish', 'cancelled_at IS' => null])
                    ->count() > 0,
                'link' => '/pages/home',
            ];
            $checklist[] = [
                'key' => 'menu',
                'label' => 'Set up your main menu',
                'done' => $locator->get('Menus')->find()->where(['location' => 'header'])->count() > 0,
                'link' => '/menus',
            ];
        }
        if ($can(Permission::ROLES_VIEW)) {
            $checklist[] = [
                'key' => 'role',
                'label' => 'Create a role for your team',
                'done' => $locator->get('Roles')->find()->where(['code !=' => RoleCatalog::SUPER_ADMIN])->count() > 0,
                'link' => '/roles',
            ];
        }
        if ($can(Permission::STAFF_VIEW)) {
            $checklist[] = [
                'key' => 'staff',
                'label' => 'Invite a store admin',
                'done' => $locator->get('StaffUsers')->find()->count() > 1,
                'link' => '/staff',
            ];
        }

        return [
            'store' => [
                'name' => $settings['general']['business_name'] !== ''
                    ? $settings['general']['business_name']
                    : ($tenant->displayName ?? ''),
                'host' => $tenant->host,
                'storefront_status' => $settings['storefront']['status'],
                'currency' => $settings['regional']['currency'],
                'timezone' => $settings['regional']['timezone'],
            ],
            'checklist' => $checklist,
        ];
    }
}
