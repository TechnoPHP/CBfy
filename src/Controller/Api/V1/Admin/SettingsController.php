<?php
declare(strict_types=1);

namespace App\Controller\Api\V1\Admin;

use App\Controller\Api\V1\AuthenticatedApiController;
use App\Settings\SettingsCatalog;
use App\Settings\SettingsService;
use Cake\Http\Response;

/**
 * Store settings: /api/v1/admin/settings (Phase 04). settings.view / settings.manage.
 */
class SettingsController extends AuthenticatedApiController
{
    /**
     * GET /settings: all groups with values, field definitions and option lists.
     *
     * @param \App\Settings\SettingsService $settings Settings.
     * @return \Cake\Http\Response
     */
    public function index(SettingsService $settings): Response
    {
        $this->request->allowMethod(['get']);

        return $this->respond(self::payload($settings->all()));
    }

    /**
     * PATCH /settings {group: {key: value}}
     *
     * @param \App\Settings\SettingsService $settings Settings.
     * @return \Cake\Http\Response
     */
    public function update(SettingsService $settings): Response
    {
        $this->request->allowMethod(['patch']);

        return $this->respond(self::payload($settings->update($this->staffActor(), (array)$this->request->getData())));
    }

    /**
     * GET /settings/history?page=&per_page=: settings, address, integration and design changes.
     *
     * @return \Cake\Http\Response
     */
    public function history(): Response
    {
        $this->request->allowMethod(['get']);
        [$page, $perPage] = $this->paging();
        $query = $this->fetchTable('AuditEvents')->find()
            ->where(['OR' => [
                ['action LIKE' => 'settings.%'],
                ['action LIKE' => 'address.%'],
                ['action LIKE' => 'integration.%'],
                ['action LIKE' => 'design.%'],
                // Phase 06: pages, menus, redirects and media changes.
                ['action LIKE' => 'page.%'],
                ['action LIKE' => 'menu.%'],
                ['action LIKE' => 'redirect.%'],
                ['action LIKE' => 'media.%'],
            ]])
            ->orderBy(['occurred_at' => 'DESC', 'id' => 'DESC'])
            ->disableHydration();
        $total = $query->count();
        $items = [];
        foreach ($query->limit($perPage)->page($page)->all() as $row) {
            $items[] = [
                'id' => (int)$row['id'],
                'occurred_at' => $row['occurred_at']?->toIso8601String(),
                'actor_type' => $row['actor_type'],
                'actor_ref' => $row['actor_ref'],
                'action' => $row['action'],
                'target_type' => $row['target_type'],
                'target_id' => $row['target_id'],
                'metadata' => $row['metadata'],
            ];
        }

        return $this->respondPage($items, $total, $page, $perPage);
    }

    /**
     * @param array<string, array<string, mixed>> $values Values.
     * @return array<string, mixed>
     */
    private static function payload(array $values): array
    {
        $fields = [];
        foreach (SettingsCatalog::definitions() as $group => $keys) {
            foreach ($keys as $key => $definition) {
                $fields[$group][$key] = array_intersect_key($definition, array_flip([
                    'type',
                    'label',
                    'max',
                    'required',
                    'options',
                ]));
            }
        }

        return [
            'values' => $values,
            'fields' => $fields,
            'options' => [
                'locales' => SettingsCatalog::options('locales'),
                'timezones' => array_keys(SettingsCatalog::options('timezones')),
                'currencies' => SettingsCatalog::options('currencies'),
                'countries' => SettingsCatalog::options('countries'),
                'storefront_statuses' => SettingsCatalog::options('storefront_statuses'),
            ],
        ];
    }
}
