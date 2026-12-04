<?php
declare(strict_types=1);

namespace App\Cms;

use Cake\Datasource\EntityInterface;
use Cake\I18n\DateTime;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;

/**
 * Which pages use which images (Phase 06, P6-D11): `media_usages` rows for page drafts and page
 * versions, kept up to date by PageService on every save and publish.
 *
 * Delete rule: an image used by a page draft, a live version or a scheduled version is blocked.
 * An image used only by old (superseded) versions may be deleted after a warning; rolling back to
 * such a version shows the page without it.
 */
final class MediaUsage
{
    public const PAGE_DRAFT = 'page_draft';

    public const PAGE_VERSION = 'page_version';

    /**
     * Replace the images recorded for one owner.
     *
     * @param string $ownerType page_draft|page_version
     * @param int $ownerId Page id (draft) or page_versions id.
     * @param list<int> $mediaIds Media ids.
     * @return void
     */
    public function record(string $ownerType, int $ownerId, array $mediaIds): void
    {
        $table = self::table();
        $table->deleteAll(['owner_type' => $ownerType, 'owner_id' => $ownerId]);
        $rows = [];
        foreach (array_values(array_unique($mediaIds)) as $id) {
            $rows[] = ['media_id' => $id, 'owner_type' => $ownerType, 'owner_id' => $ownerId];
        }
        if ($rows !== []) {
            $table->saveManyOrFail($table->newEntities($rows, ['accessibleFields' => ['*' => true]]));
        }
    }

    /**
     * Where pages use an image.
     *
     * @param int $mediaId Media id.
     * @return list<array{page: string, title: string, where: string, version: int|null}>
     *   where: draft|live|scheduled|old
     */
    public function usage(int $mediaId): array
    {
        return $this->usageFor([$mediaId])[$mediaId] ?? [];
    }

    /**
     * @param list<int> $mediaIds Media ids.
     * @return array<int, list<array{page: string, title: string, where: string, version: int|null}>>
     */
    public function usageFor(array $mediaIds): array
    {
        if ($mediaIds === []) {
            return [];
        }
        $rows = self::table()->find()->where(['media_id IN' => $mediaIds])->all();
        $draftPages = [];
        $versionIds = [];
        foreach ($rows as $row) {
            if ($row->get('owner_type') === self::PAGE_DRAFT) {
                $draftPages[(int)$row->get('owner_id')][] = (int)$row->get('media_id');
            } else {
                $versionIds[(int)$row->get('owner_id')][] = (int)$row->get('media_id');
            }
        }
        $locator = TableRegistry::getTableLocator();
        $versions = $versionIds === [] ? [] : $locator->get('PageVersions')->find()
            ->select(['id', 'page_id', 'version_no'])
            ->where(['id IN' => array_keys($versionIds)])
            ->all()->toList();
        $pageIds = array_values(array_unique(array_merge(
            array_keys($draftPages),
            array_map(fn(EntityInterface $v): int => (int)$v->get('page_id'), $versions),
        )));
        if ($pageIds === []) {
            return [];
        }
        $pages = [];
        $pageRows = $locator->get('Pages')->find()
            ->select(['id', 'uuid', 'title'])
            ->where(['id IN' => $pageIds])
            ->all();
        foreach ($pageRows as $p) {
            $pages[(int)$p->get('id')] = ['uuid' => (string)$p->get('uuid'), 'title' => (string)$p->get('title')];
        }
        $states = self::versionStates($pageIds);
        $out = [];
        foreach ($draftPages as $pageId => $ids) {
            foreach ($ids as $mediaId) {
                if (isset($pages[$pageId])) {
                    $out[$mediaId][] = $pages[$pageId] + ['where' => 'draft', 'version' => null];
                }
            }
        }
        foreach ($versions as $version) {
            $pageId = (int)$version->get('page_id');
            $no = (int)$version->get('version_no');
            foreach ($versionIds[(int)$version->get('id')] ?? [] as $mediaId) {
                if (isset($pages[$pageId])) {
                    $out[$mediaId][] = $pages[$pageId] + ['where' => $states[$pageId][$no] ?? 'old', 'version' => $no];
                }
            }
        }
        $result = [];
        foreach ($out as $mediaId => $uses) {
            $result[$mediaId] = array_map(
                fn(array $u): array => [
                    'page' => $u['uuid'],
                    'title' => $u['title'],
                    'where' => $u['where'],
                    'version' => $u['version'],
                ],
                $uses,
            );
        }

        return $result;
    }

    /**
     * Uses that block deleting an image (empty = it may be deleted).
     *
     * @param int $mediaId Media id.
     * @return list<array{page: string, title: string, where: string, version: int|null}>
     */
    public function blocking(int $mediaId): array
    {
        return array_values(array_filter(
            $this->usage($mediaId),
            fn(array $use): bool => $use['where'] !== 'old',
        ));
    }

    /**
     * Forget an image (after it was deleted).
     *
     * @param int $mediaId Media id.
     * @return void
     */
    public function forget(int $mediaId): void
    {
        self::table()->deleteAll(['media_id' => $mediaId]);
    }

    /**
     * For each page: version_no => live|scheduled|old.
     *
     * @param list<int> $pageIds Page ids.
     * @return array<int, array<int, string>>
     */
    public static function versionStates(array $pageIds): array
    {
        if ($pageIds === []) {
            return [];
        }
        $now = DateTime::now();
        $byPage = [];
        $liveFound = [];
        $versions = TableRegistry::getTableLocator()->get('PageVersions')->find()
            ->select(['page_id', 'version_no', 'go_live_at', 'cancelled_at'])
            ->where(['page_id IN' => $pageIds])
            ->orderBy(['go_live_at' => 'DESC', 'version_no' => 'DESC'])
            ->all();
        foreach ($versions as $v) {
            $pageId = (int)$v->get('page_id');
            $no = (int)$v->get('version_no');
            if ($v->get('cancelled_at') !== null) {
                $byPage[$pageId][$no] = 'old';
            } elseif ($v->get('go_live_at') > $now) {
                $byPage[$pageId][$no] = 'scheduled';
            } elseif (!isset($liveFound[$pageId])) {
                // The newest version that has gone live (an unpublish marker counts: it hides the page).
                $byPage[$pageId][$no] = 'live';
                $liveFound[$pageId] = true;
            } else {
                $byPage[$pageId][$no] = 'old';
            }
        }

        return $byPage;
    }

    /**
     * @return \Cake\ORM\Table
     */
    private static function table(): Table
    {
        return TableRegistry::getTableLocator()->get('MediaUsages');
    }
}
