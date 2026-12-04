<?php
declare(strict_types=1);

namespace App\Cms;

use App\Auth\Actor;
use App\Auth\AuditLogger;
use App\Cms\Fields\FieldContext;
use App\Cms\Menu\MenuCache;
use App\Cms\Widgets\WidgetRegistry;
use App\Error\ApiException;
use App\Error\ErrorCode;
use App\Settings\SettingsService;
use App\Storefront\Design\DesignService;
use App\Storefront\Design\StorefrontAssetService;
use Cake\Datasource\EntityInterface;
use Cake\I18n\DateTime;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Utility\Text;
use DateTimeZone;
use Throwable;

/**
 * CMS pages (Phase 06, plan §5–§6).
 *
 * - Each page has ONE DRAFT (the `pages` row). The builder saves there with `revision` locking; the
 *   public storefront never reads it.
 * - PUBLISH copies the draft into `page_versions` as the next version, live now or at a chosen time.
 *   The storefront serves, per page, the version with the latest passed go-live time (P6-D7), so
 *   scheduling needs no cron. A scheduled version can be cancelled before it goes live.
 * - ROLLBACK publishes a copy of an old version; LOAD copies an old version into the draft.
 * - UNPUBLISH adds a marker version: the page is no longer served (the home page falls back to the
 *   layout's built-in home page).
 * - ARCHIVE takes a page off the storefront (410 or a redirect); RESTORE makes it an unpublished
 *   draft again.
 * - The HOME page (is_home) has no address; it is created and seeded on first use (P6-D1).
 */
final class PageService
{
    public const STATES = ['draft', 'published', 'changes', 'scheduled', 'archived'];

    private const SLUG = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    private const EDITABLE = [
        'title', 'slug', 'template', 'seo_title', 'seo_description', 'noindex', 'featured_media_id', 'content',
    ];

    /**
     * @param \App\Cms\Widgets\WidgetRegistry $widgets Widgets.
     * @param \App\Cms\RedirectService $redirects Redirects.
     * @param \App\Storefront\Design\StorefrontAssetService $media Media.
     * @param \App\Settings\SettingsService $settings Settings (time zone).
     * @param \App\Storefront\Design\DesignService $designs Designs (home page seed).
     * @param \App\Auth\AuditLogger $audit Audit.
     * @param \App\Cms\MediaUsage $usage Media usage.
     */
    public function __construct(
        private readonly WidgetRegistry $widgets,
        private readonly RedirectService $redirects,
        private readonly StorefrontAssetService $media,
        private readonly SettingsService $settings,
        private readonly DesignService $designs,
        private readonly AuditLogger $audit,
        private readonly MediaUsage $usage = new MediaUsage(),
    ) {
    }

    // ------------------------------------------------------------------ admin: lists and reads

    /**
     * @param int $page Page.
     * @param int $perPage Per page.
     * @param string|null $state draft|published|changes|scheduled|archived
     * @param string|null $search Title or address.
     * @return array{0: list<array<string, mixed>>, 1: int}
     */
    public function list(int $page, int $perPage, ?string $state = null, ?string $search = null): array
    {
        $rows = array_values(self::pages()->find()
            ->orderBy(['is_home' => 'DESC', 'modified' => 'DESC'])
            ->all()->toList());
        $search = mb_strtolower(trim((string)$search));
        $summaries = $this->summaries($rows);
        $items = [];
        foreach ($rows as $row) {
            $item = $summaries[(int)$row->get('id')];
            if ($state !== null && $state !== '' && $item['state'] !== $state) {
                continue;
            }
            $haystack = mb_strtolower($item['title'] . ' ' . ($item['slug'] ?? ''));
            if ($search !== '' && !str_contains($haystack, $search)) {
                continue;
            }
            $items[] = $item;
        }

        return [array_slice($items, ($page - 1) * $perPage, $perPage), count($items)];
    }

    /**
     * Everything the editor needs for one page.
     *
     * @param string $uuid Page uuid.
     * @return array<string, mixed>
     */
    public function get(string $uuid): array
    {
        $row = $this->row($uuid);
        $summary = $this->summaries([$row])[(int)$row->get('id')];
        $names = $this->staffNames();

        return $summary + [
            'draft' => [
                'revision' => (int)$row->get('revision'),
                'title' => (string)$row->get('title'),
                'slug' => $row->get('slug'),
                'template' => (string)$row->get('template'),
                'seo_title' => (string)($row->get('seo_title') ?? ''),
                'seo_description' => (string)($row->get('seo_description') ?? ''),
                'noindex' => (bool)$row->get('noindex'),
                'featured_media_id' => $row->get('featured_media_id') === null
                    ? null
                    : (int)$row->get('featured_media_id'),
                'content' => PageContent::resolve($row->get('content'), $this->widgets),
                'modified' => $row->get('modified')?->toIso8601String(),
                'updated_by_name' => $names[(int)$row->get('updated_by')] ?? null,
            ],
        ];
    }

    /**
     * The home page, created and seeded from the current layout's hero on first use (P6-D1).
     *
     * @param \App\Auth\Actor|null $actor Actor (null: read-only, return null when missing).
     * @return array<string, mixed>|null
     */
    public function home(?Actor $actor): ?array
    {
        $row = self::pages()->find()->where(['is_home' => true])->first();
        if ($row instanceof EntityInterface) {
            return $this->get((string)$row->get('uuid'));
        }
        if ($actor === null) {
            return null;
        }
        $content = $this->homeSeed();
        $table = self::pages();
        try {
            $row = $table->saveOrFail($table->newEntity([
                'uuid' => Text::uuid(),
                'is_home' => true,
                'status' => 'active',
                'title' => 'Home page',
                'slug' => null,
                'template' => 'full_width',
                'noindex' => false,
                'content' => $content,
                'revision' => 0,
                'created_by' => $actor->staffUserId(),
                'updated_by' => $actor->staffUserId(),
            ], ['accessibleFields' => ['*' => true]]));
        } catch (Throwable $e) {
            // Two admins opened the home page at the same moment: the other one created it.
            $row = self::pages()->find()->where(['is_home' => true])->first();
            if (!$row instanceof EntityInterface) {
                throw $e;
            }

            return $this->get((string)$row->get('uuid'));
        }
        $this->usage->record(MediaUsage::PAGE_DRAFT, (int)$row->get('id'), $this->mediaIds($content));
        $this->audit->record($actor, 'page.created', 'page', (string)$row->get('uuid'), ['home' => true]);

        return $this->get((string)$row->get('uuid'));
    }

    // ------------------------------------------------------------------ admin: changes

    /**
     * @param \App\Auth\Actor $actor Actor.
     * @param array<string, mixed> $data title, slug?, template?
     * @return array<string, mixed>
     */
    public function create(Actor $actor, array $data): array
    {
        $title = $data['title'] ?? null;
        $errors = [];
        if (!self::validTitle($title)) {
            $errors['title'] = ['Enter a title of at most 120 characters.'];
        }
        $slug = $data['slug'] ?? null;
        if ($slug === null || $slug === '') {
            $slug = is_string($title) ? $this->freeSlug(self::slugify($title)) : null;
        } elseif (!is_string($slug) || !preg_match(self::SLUG, $slug) || strlen($slug) > 120) {
            $errors['slug'] = ['Use lower-case letters, numbers and dashes, such as about-us.'];
        } elseif ($this->slugTaken($slug, null)) {
            $errors['slug'] = ['Another page already uses this address.'];
        }
        $template = $data['template'] ?? PageTemplates::DEFAULT;
        if (!PageTemplates::valid($template)) {
            $errors['template'] = ['Choose one of the page templates.'];
        }
        if ($errors !== []) {
            throw ApiException::validation($errors);
        }
        $table = self::pages();
        $row = $table->saveOrFail($table->newEntity([
            'uuid' => Text::uuid(),
            'is_home' => null,
            'status' => 'active',
            'title' => trim((string)$title),
            'slug' => $slug,
            'template' => $template,
            'noindex' => false,
            'content' => PageContent::empty(),
            'revision' => 0,
            'created_by' => $actor->staffUserId(),
            'updated_by' => $actor->staffUserId(),
        ], ['accessibleFields' => ['*' => true]]));
        $this->audit->record($actor, 'page.created', 'page', (string)$row->get('uuid'), [
            'title' => $row->get('title'),
        ]);

        return $this->get((string)$row->get('uuid'));
    }

    /**
     * Save the draft (autosave and explicit saves).
     *
     * @param \App\Auth\Actor $actor Actor.
     * @param string $uuid Page uuid.
     * @param array<string, mixed> $changes revision + any of EDITABLE.
     * @return array<string, mixed>
     */
    public function save(Actor $actor, string $uuid, array $changes): array
    {
        $row = $this->row($uuid);
        $this->assertEditable($row);
        self::checkRevision($changes['revision'] ?? null, (int)$row->get('revision'));
        [$errors, $values] = $this->validateDraft($row, $changes);
        if ($errors !== []) {
            throw ApiException::validation($errors);
        }
        $changed = [];
        foreach ($values as $field => $value) {
            $current = $field === 'content' ? $row->get('content') : $row->get($field);
            if (json_encode($current) !== json_encode($value)) {
                $changed[] = $field;
            }
        }
        $table = self::pages();
        $table->getConnection()->transactional(function () use ($table, $row, $values, $actor): void {
            $locked = $table->find()->where(['id' => $row->get('id')])->epilog('FOR UPDATE')->firstOrFail();
            if ((int)$locked->get('revision') !== (int)$row->get('revision')) {
                throw self::stale();
            }
            $locked->patch($values + [
                'revision' => (int)$row->get('revision') + 1,
                'updated_by' => $actor->staffUserId(),
            ], ['guard' => false]);
            $table->saveOrFail($locked);
            if (array_key_exists('content', $values) || array_key_exists('featured_media_id', $values)) {
                $this->usage->record(MediaUsage::PAGE_DRAFT, (int)$locked->get('id'), $this->draftMediaIds($locked));
            }
        });
        if ($changed !== []) {
            $this->audit->record($actor, 'page.saved', 'page', $uuid, ['fields' => $changed]);
        }

        return $this->get($uuid);
    }

    /**
     * Discard draft changes: the draft becomes the live version again.
     *
     * @param \App\Auth\Actor $actor Actor.
     * @param string $uuid Page uuid.
     * @return array<string, mixed>
     */
    public function discard(Actor $actor, string $uuid): array
    {
        $row = $this->row($uuid);
        $this->assertEditable($row);
        $live = $this->liveVersionRow((int)$row->get('id'));
        if ($live === null || $live->get('source') === 'unpublish') {
            throw ApiException::validation(['page' => ['This page has no published version to go back to.']]);
        }
        $this->copyIntoDraft($actor, $row, $live);
        $this->audit->record($actor, 'page.draft_discarded', 'page', $uuid);

        return $this->get($uuid);
    }

    /**
     * @param \App\Auth\Actor $actor Actor.
     * @param string $uuid Page uuid.
     * @return array<string, mixed>
     */
    public function duplicate(Actor $actor, string $uuid): array
    {
        $row = $this->row($uuid);
        $title = mb_substr('Copy of ' . (string)$row->get('title'), 0, 120);
        $base = $row->get('slug') !== null ? (string)$row->get('slug') . '-copy' : 'home-copy';
        $table = self::pages();
        $copy = $table->saveOrFail($table->newEntity([
            'uuid' => Text::uuid(),
            'is_home' => null,
            'status' => 'active',
            'title' => $title,
            'slug' => $this->freeSlug($base),
            'template' => $row->get('template'),
            'seo_title' => $row->get('seo_title'),
            'seo_description' => $row->get('seo_description'),
            'noindex' => (bool)$row->get('noindex'),
            'featured_media_id' => $row->get('featured_media_id'),
            'content' => self::renewIds(PageContent::resolve($row->get('content'), $this->widgets)),
            'revision' => 0,
            'created_by' => $actor->staffUserId(),
            'updated_by' => $actor->staffUserId(),
        ], ['accessibleFields' => ['*' => true]]));
        $this->usage->record(MediaUsage::PAGE_DRAFT, (int)$copy->get('id'), $this->draftMediaIds($copy));
        $this->audit->record($actor, 'page.duplicated', 'page', (string)$copy->get('uuid'), ['from' => $uuid]);

        return $this->get((string)$copy->get('uuid'));
    }

    /**
     * Publish the draft now, or at a later time.
     *
     * @param \App\Auth\Actor $actor Actor.
     * @param string $uuid Page uuid.
     * @param mixed $revision Draft revision the admin saw.
     * @param mixed $goLiveAt null/'' = now; 'YYYY-MM-DDTHH:MM' (store time zone) or ISO 8601.
     * @param mixed $note Optional note.
     * @return array<string, mixed> The page after publishing.
     */
    public function publish(Actor $actor, string $uuid, mixed $revision, mixed $goLiveAt, mixed $note): array
    {
        $row = $this->row($uuid);
        $this->assertEditable($row);
        self::checkRevision($revision, (int)$row->get('revision'));
        $note = self::validNote($note);
        $when = $this->goLiveAt($goLiveAt);
        // Re-validate everything against the current widgets and references.
        [$errors] = $this->validateDraft($row, ['content' => $row->get('content')]);
        if ($errors !== []) {
            throw ApiException::validation($errors, 'The page has problems to fix before it can be published.');
        }
        $slug = $row->get('slug');
        if (is_string($slug) && $this->liveSlugTaken($slug, (int)$row->get('id'))) {
            throw ApiException::validation(['slug' => [
                'Another published page still uses this address. '
                    . 'Change this page\'s address or the other page\'s first.',
            ]]);
        }
        $before = $this->liveVersionRow((int)$row->get('id'));
        $version = $this->insertVersion($actor, $row, [
            'title' => $row->get('title'),
            'slug' => $slug,
            'template' => $row->get('template'),
            'seo_title' => $row->get('seo_title'),
            'seo_description' => $row->get('seo_description'),
            'noindex' => (bool)$row->get('noindex'),
            'featured_media_id' => $row->get('featured_media_id'),
            'content' => PageContent::resolve($row->get('content'), $this->widgets),
            'go_live_at' => $when,
            'source' => 'publish',
            'note' => $note,
        ], (int)$row->get('revision'));
        $this->afterVersion($row, $before, $version);
        $scheduled = $when > DateTime::now();
        $this->audit->record($actor, $scheduled ? 'page.scheduled' : 'page.published', 'page', $uuid, [
            'version' => (int)$version->get('version_no'),
            'go_live_at' => $when->toIso8601String(),
        ]);

        return $this->get($uuid);
    }

    /**
     * Stop serving a page (the home page falls back to the layout's home page).
     *
     * @param \App\Auth\Actor $actor Actor.
     * @param string $uuid Page uuid.
     * @return array<string, mixed>
     */
    public function unpublish(Actor $actor, string $uuid): array
    {
        $row = $this->row($uuid);
        $this->assertEditable($row);
        $live = $this->liveVersionRow((int)$row->get('id'));
        if ($live === null || $live->get('source') === 'unpublish') {
            throw ApiException::validation(['page' => ['This page is not published.']]);
        }
        $this->insertVersion($actor, $row, [
            'title' => $live->get('title'),
            'slug' => $live->get('slug'),
            'template' => $live->get('template'),
            'noindex' => (bool)$live->get('noindex'),
            'content' => null,
            'go_live_at' => DateTime::now(),
            'source' => 'unpublish',
        ]);
        MenuCache::clear();
        $this->audit->record($actor, 'page.unpublished', 'page', $uuid);

        return $this->get($uuid);
    }

    /**
     * Cancel a scheduled version before it goes live.
     *
     * @param \App\Auth\Actor $actor Actor.
     * @param string $uuid Page uuid.
     * @param int $versionNo Version.
     * @return array<string, mixed>
     */
    public function cancelSchedule(Actor $actor, string $uuid, int $versionNo): array
    {
        $row = $this->row($uuid);
        $version = self::versionsTable()->find()
            ->where(['page_id' => $row->get('id'), 'version_no' => $versionNo])
            ->first();
        if (!$version instanceof EntityInterface) {
            throw new ApiException(ErrorCode::NOT_FOUND, 'Version not found.', 404);
        }
        $changed = self::versionsTable()->updateAll(
            ['cancelled_at' => DateTime::now(), 'cancelled_by' => $actor->staffUserId()],
            ['id' => $version->get('id'), 'cancelled_at IS' => null, 'go_live_at >' => DateTime::now()],
        );
        if ($changed === 0) {
            throw new ApiException(
                ErrorCode::CONFLICT,
                'This version is not scheduled any more (it has gone live or was cancelled).',
                409,
            );
        }
        $this->audit->record($actor, 'page.schedule_cancelled', 'page', $uuid, ['version' => $versionNo]);

        return $this->get($uuid);
    }

    /**
     * Take a page off the storefront: visitors get 410 Gone or a redirect.
     *
     * @param \App\Auth\Actor $actor Actor.
     * @param string $uuid Page uuid.
     * @param mixed $action gone|redirect
     * @param mixed $to Redirect target (store path or https address).
     * @return array<string, mixed>
     */
    public function archive(Actor $actor, string $uuid, mixed $action, mixed $to): array
    {
        $row = $this->row($uuid);
        if ($row->get('is_home')) {
            throw ApiException::validation(['page' => ['The home page can\'t be archived.']]);
        }
        if ($row->get('status') === 'archived') {
            throw ApiException::validation(['page' => ['This page is already archived.']]);
        }
        $action = $action ?? 'gone';
        if (!in_array($action, ['gone', 'redirect'], true)) {
            throw ApiException::validation(['action' => ['Choose "gone" or "redirect".']]);
        }
        $target = null;
        if ($action === 'redirect') {
            $target = RedirectService::validTarget($to);
            if ($target === null) {
                throw ApiException::validation([
                    'to' => ['Use a path on this store starting with / or an address starting with https://.'],
                ]);
            }
        }
        $row->patch([
            'status' => 'archived',
            'archive_action' => $action,
            'archive_redirect' => $target,
            'updated_by' => $actor->staffUserId(),
        ], ['guard' => false]);
        self::pages()->saveOrFail($row);
        MenuCache::clear();
        $this->audit->record($actor, 'page.archived', 'page', $uuid, ['action' => $action, 'to' => $target]);

        return $this->get($uuid);
    }

    /**
     * Restore an archived page as an unpublished draft.
     *
     * @param \App\Auth\Actor $actor Actor.
     * @param string $uuid Page uuid.
     * @return array<string, mixed>
     */
    public function restore(Actor $actor, string $uuid): array
    {
        $row = $this->row($uuid);
        if ($row->get('status') !== 'archived') {
            throw ApiException::validation(['page' => ['This page is not archived.']]);
        }
        $live = $this->liveVersionRow((int)$row->get('id'));
        if ($live !== null && $live->get('source') !== 'unpublish') {
            $this->insertVersion($actor, $row, [
                'title' => $live->get('title'),
                'slug' => $live->get('slug'),
                'template' => $live->get('template'),
                'noindex' => (bool)$live->get('noindex'),
                'content' => null,
                'go_live_at' => DateTime::now(),
                'source' => 'unpublish',
                'note' => 'Restored from the archive',
            ]);
        }
        $row = $this->row($uuid);
        $row->patch([
            'status' => 'active',
            'archive_action' => null,
            'archive_redirect' => null,
            'updated_by' => $actor->staffUserId(),
        ], ['guard' => false]);
        self::pages()->saveOrFail($row);
        MenuCache::clear();
        $this->audit->record($actor, 'page.restored', 'page', $uuid);

        return $this->get($uuid);
    }

    /**
     * @param string $uuid Page uuid.
     * @param int $page Page.
     * @param int $perPage Per page.
     * @return array{0: list<array<string, mixed>>, 1: int}
     */
    public function versions(string $uuid, int $page, int $perPage): array
    {
        $row = $this->row($uuid);
        $pageId = (int)$row->get('id');
        $query = self::versionsTable()->find()->where(['page_id' => $pageId])->orderBy(['version_no' => 'DESC']);
        $total = $query->count();
        $states = MediaUsage::versionStates([$pageId])[$pageId] ?? [];
        $names = $this->staffNames();
        $items = [];
        foreach ($query->limit($perPage)->page($page)->all() as $v) {
            $no = (int)$v->get('version_no');
            $state = $v->get('cancelled_at') !== null ? 'cancelled' : ($states[$no] ?? 'old');
            $items[] = [
                'version' => $no,
                'state' => $state,
                'source' => (string)$v->get('source'),
                'title' => (string)$v->get('title'),
                'slug' => $v->get('slug'),
                'note' => $v->get('note'),
                'rolled_back_from' => $v->get('rolled_back_from') === null ? null : (int)$v->get('rolled_back_from'),
                'go_live_at' => $v->get('go_live_at')?->toIso8601String(),
                'published_at' => $v->get('published_at')?->toIso8601String(),
                'published_by_name' => $names[(int)$v->get('published_by')] ?? null,
            ];
        }

        return [$items, $total];
    }

    /**
     * Copy an old version into the draft (publishes nothing).
     *
     * @param \App\Auth\Actor $actor Actor.
     * @param string $uuid Page uuid.
     * @param int $versionNo Version.
     * @return array<string, mixed>
     */
    public function loadVersion(Actor $actor, string $uuid, int $versionNo): array
    {
        $row = $this->row($uuid);
        $this->assertEditable($row);
        $version = $this->versionRow((int)$row->get('id'), $versionNo);
        $this->copyIntoDraft($actor, $row, $version);
        $this->audit->record($actor, 'page.version_loaded', 'page', $uuid, ['version' => $versionNo]);

        return $this->get($uuid);
    }

    /**
     * Publish a copy of an old version now.
     *
     * @param \App\Auth\Actor $actor Actor.
     * @param string $uuid Page uuid.
     * @param int $versionNo Version.
     * @param mixed $note Note.
     * @return array<string, mixed>
     */
    public function rollback(Actor $actor, string $uuid, int $versionNo, mixed $note): array
    {
        $row = $this->row($uuid);
        $this->assertEditable($row);
        $note = self::validNote($note);
        $old = $this->versionRow((int)$row->get('id'), $versionNo);
        $slug = $old->get('slug');
        if (is_string($slug) && $this->liveSlugTaken($slug, (int)$row->get('id'))) {
            throw ApiException::validation(['version' => [
                'Another published page now uses the address of this version, so it can\'t be restored.',
            ]]);
        }
        $before = $this->liveVersionRow((int)$row->get('id'));
        $version = $this->insertVersion($actor, $row, [
            'title' => $old->get('title'),
            'slug' => $slug,
            'template' => PageTemplates::valid($old->get('template')) ? $old->get('template') : PageTemplates::DEFAULT,
            'seo_title' => $old->get('seo_title'),
            'seo_description' => $old->get('seo_description'),
            'noindex' => (bool)$old->get('noindex'),
            'featured_media_id' => $old->get('featured_media_id'),
            'content' => PageContent::resolve($old->get('content'), $this->widgets),
            'go_live_at' => DateTime::now(),
            'source' => 'rollback',
            'rolled_back_from' => $versionNo,
            'note' => $note,
        ]);
        $this->afterVersion($row, $before, $version);
        $this->audit->record($actor, 'page.rolled_back', 'page', $uuid, [
            'version' => (int)$version->get('version_no'),
            'restored_version' => $versionNo,
        ]);

        return $this->get($uuid);
    }

    // ------------------------------------------------------------------ storefront

    /**
     * What the storefront serves at /pages/<slug>.
     *
     * @param string $slug Slug.
     * @return array{state: string, page?: array<string, mixed>, to?: string|null}|null
     *   live (page), gone, redirect (to); null = nothing here.
     */
    public function publicBySlug(string $slug): ?array
    {
        if (!preg_match(self::SLUG, $slug) || strlen($slug) > 120) {
            return null;
        }
        $pageIds = self::versionsTable()->find()
            ->select(['page_id'])
            ->distinct(['page_id'])
            ->where(['slug' => $slug, 'cancelled_at IS' => null, 'go_live_at <=' => DateTime::now()])
            ->all()->extract('page_id')->toList();
        foreach ($pageIds as $pageId) {
            $live = $this->liveVersionRow((int)$pageId);
            if ($live === null || $live->get('slug') !== $slug) {
                continue;
            }
            $page = self::pages()->find()->where(['id' => $pageId])->first();
            if (!$page instanceof EntityInterface || $page->get('is_home')) {
                continue;
            }
            if ($page->get('status') === 'archived') {
                return $page->get('archive_action') === 'redirect' && is_string($page->get('archive_redirect'))
                    ? ['state' => 'redirect', 'to' => (string)$page->get('archive_redirect')]
                    : ['state' => 'gone'];
            }
            if ($live->get('source') === 'unpublish') {
                return null;
            }

            return ['state' => 'live', 'page' => $this->presentVersion($page, $live)];
        }

        return null;
    }

    /**
     * The published home page, or null (the layout's built-in home page is shown).
     *
     * @return array<string, mixed>|null
     */
    public function publicHome(): ?array
    {
        $page = self::pages()->find()->where(['is_home' => true])->first();
        if (!$page instanceof EntityInterface) {
            return null;
        }
        $live = $this->liveVersionRow((int)$page->get('id'));
        if ($live === null || $live->get('source') === 'unpublish') {
            return null;
        }

        return $this->presentVersion($page, $live);
    }

    /**
     * A page's draft or one of its versions, for a staff preview.
     *
     * @param string $uuid Page uuid.
     * @param int|null $versionNo Version, or null for the draft.
     * @return array<string, mixed>|null
     */
    public function preview(string $uuid, ?int $versionNo): ?array
    {
        if (!preg_match('/^[0-9a-f-]{36}$/', $uuid)) {
            return null;
        }
        $page = self::pages()->find()->where(['uuid' => $uuid])->first();
        if (!$page instanceof EntityInterface) {
            return null;
        }
        if ($versionNo === null) {
            return [
                'uuid' => $uuid,
                'is_home' => (bool)$page->get('is_home'),
                'title' => (string)$page->get('title'),
                'slug' => $page->get('slug'),
                'template' => (string)$page->get('template'),
                'seo_title' => (string)($page->get('seo_title') ?? ''),
                'seo_description' => (string)($page->get('seo_description') ?? ''),
                'noindex' => true,
                'featured_media_id' => $page->get('featured_media_id'),
                'content' => PageContent::resolve($page->get('content'), $this->widgets),
                'version' => null,
            ];
        }
        $version = self::versionsTable()->find()
            ->where(['page_id' => $page->get('id'), 'version_no' => $versionNo, 'source !=' => 'unpublish'])
            ->first();

        return $version instanceof EntityInterface ? $this->presentVersion($page, $version) : null;
    }

    /**
     * A form widget on a LIVE page (form submissions trust only published settings).
     *
     * @param mixed $uuid Page uuid.
     * @param mixed $widgetId Widget id.
     * @param string $type contact_form|newsletter
     * @return array{page: array<string, mixed>, path: string, settings: array<string, mixed>}|null
     */
    public function liveFormWidget(mixed $uuid, mixed $widgetId, string $type): ?array
    {
        if (!is_string($uuid) || !is_string($widgetId) || !preg_match('/^[0-9a-f-]{36}$/', $uuid)) {
            return null;
        }
        $page = self::pages()->find()->where(['uuid' => $uuid, 'status' => 'active'])->first();
        if (!$page instanceof EntityInterface) {
            return null;
        }
        $live = $this->liveVersionRow((int)$page->get('id'));
        if ($live === null || $live->get('source') === 'unpublish') {
            return null;
        }
        $presented = $this->presentVersion($page, $live);
        foreach ($presented['content']['sections'] as $section) {
            foreach ($section['columns'] as $column) {
                foreach ($column['widgets'] as $widget) {
                    if ($widget['id'] === $widgetId && $widget['type'] === $type) {
                        return [
                            'page' => $presented,
                            'path' => $page->get('is_home') ? '/' : '/pages/' . (string)$live->get('slug'),
                            'settings' => $widget['settings'],
                        ];
                    }
                }
            }
        }

        return null;
    }

    /**
     * Storefront addresses of LIVE pages (for links in widgets and menus).
     *
     * @param list<string> $uuids Page uuids.
     * @return array<string, string> uuid => path
     */
    public function livePaths(array $uuids): array
    {
        if ($uuids === []) {
            return [];
        }
        $out = [];
        $pages = self::pages()->find()->where(['uuid IN' => $uuids, 'status' => 'active'])->all();
        foreach ($pages as $page) {
            $live = $this->liveVersionRow((int)$page->get('id'));
            if ($live === null || $live->get('source') === 'unpublish') {
                continue;
            }
            $out[(string)$page->get('uuid')] = $page->get('is_home') ? '/' : '/pages/' . (string)$live->get('slug');
        }

        return $out;
    }

    /**
     * Pages a link can point to (link pickers in the builder and the menu editor).
     *
     * @return list<array{uuid: string, title: string, slug: string|null, is_home: bool, live: bool}>
     */
    public function linkTargets(): array
    {
        $rows = array_values(self::pages()->find()
            ->where(['status' => 'active'])
            ->orderBy(['is_home' => 'DESC', 'title' => 'ASC'])
            ->all()
            ->toList());
        $live = $this->livePaths(
            array_values(array_map(fn(EntityInterface $r): string => (string)$r->get('uuid'), $rows)),
        );

        return array_values(array_map(fn(EntityInterface $r): array => [
            'uuid' => (string)$r->get('uuid'),
            'title' => (string)$r->get('title'),
            'slug' => $r->get('slug') === null ? null : (string)$r->get('slug'),
            'is_home' => (bool)$r->get('is_home'),
            'live' => isset($live[(string)$r->get('uuid')]),
        ], $rows));
    }

    /**
     * Whether a page uuid exists (link validation).
     *
     * @return callable(string): bool
     */
    public function existsLookup(): callable
    {
        $uuids = null;

        return function (string $uuid) use (&$uuids): bool {
            $uuids ??= array_flip(array_map(
                'strval',
                self::pages()->find()->select(['uuid'])->all()->extract('uuid')->toList(),
            ));

            return isset($uuids[$uuid]);
        };
    }

    // ------------------------------------------------------------------ internals

    /**
     * @param \Cake\Datasource\EntityInterface $row Page.
     * @param array<string, mixed> $changes Changes.
     * @return array{0: array<string, list<string>>, 1: array<string, mixed>}
     */
    private function validateDraft(EntityInterface $row, array $changes): array
    {
        $errors = [];
        $values = [];
        foreach (array_keys($changes) as $key) {
            if ($key !== 'revision' && !in_array($key, self::EDITABLE, true)) {
                $errors[(string)$key] = ['This field can\'t be changed here.'];
            }
        }
        $home = (bool)$row->get('is_home');
        if (array_key_exists('title', $changes)) {
            $title = $changes['title'];
            if (!self::validTitle($title)) {
                $errors['title'] = ['Enter a title of at most 120 characters.'];
            } else {
                $values['title'] = trim($title);
            }
        }
        if (array_key_exists('slug', $changes)) {
            $slug = $changes['slug'];
            if ($home) {
                if ($slug !== null && $slug !== '') {
                    $errors['slug'] = ['The home page has no address of its own.'];
                }
            } elseif (!is_string($slug) || !preg_match(self::SLUG, $slug) || strlen($slug) > 120) {
                $errors['slug'] = ['Use lower-case letters, numbers and dashes, such as about-us.'];
            } elseif ($this->slugTaken($slug, (int)$row->get('id'))) {
                $errors['slug'] = ['Another page already uses this address.'];
            } else {
                $values['slug'] = $slug;
            }
        }
        if (array_key_exists('template', $changes)) {
            if (!PageTemplates::valid($changes['template'])) {
                $errors['template'] = ['Choose one of the page templates.'];
            } else {
                $values['template'] = $changes['template'];
            }
        }
        foreach (['seo_title' => 70, 'seo_description' => 320] as $field => $max) {
            if (!array_key_exists($field, $changes)) {
                continue;
            }
            $value = $changes[$field] ?? '';
            if (!is_string($value) || mb_strlen(trim($value)) > $max || preg_match('/[\x00-\x1F\x7F]/', $value)) {
                $errors[$field] = ["Use at most {$max} characters on one line."];
            } else {
                $values[$field] = trim($value) === '' ? null : trim($value);
            }
        }
        if (array_key_exists('noindex', $changes)) {
            if (!is_bool($changes['noindex'])) {
                $errors['noindex'] = ['Choose yes or no.'];
            } else {
                $values['noindex'] = $changes['noindex'];
            }
        }
        $context = new FieldContext($this->media->kindLookup(), $this->existsLookup());
        if (array_key_exists('featured_media_id', $changes)) {
            $id = $changes['featured_media_id'];
            if ($id !== null && (!is_int($id) || $context->mediaKind($id) === null)) {
                $errors['featured_media_id'] = ['Choose an image from the media library.'];
            } else {
                $values['featured_media_id'] = $id;
            }
        }
        if (array_key_exists('content', $changes)) {
            [$contentErrors, $content] = PageContent::validate($changes['content'], $this->widgets, $context);
            $errors += $contentErrors;
            $values['content'] = $content;
        }

        return [$errors, $values];
    }

    /**
     * @param \App\Auth\Actor $actor Actor.
     * @param \Cake\Datasource\EntityInterface $page Page.
     * @param array<string, mixed> $values Version values.
     * @param int|null $expectedRevision Draft revision to check inside the transaction.
     * @return \Cake\Datasource\EntityInterface
     */
    private function insertVersion(
        Actor $actor,
        EntityInterface $page,
        array $values,
        ?int $expectedRevision = null,
    ): EntityInterface {
        $table = self::versionsTable();
        $insert = function () use ($table, $page, $values, $actor, $expectedRevision): EntityInterface {
            $locked = self::pages()->find()->where(['id' => $page->get('id')])->epilog('FOR UPDATE')->firstOrFail();
            if ($expectedRevision !== null && (int)$locked->get('revision') !== $expectedRevision) {
                throw self::stale();
            }
            $max = $table->find()->select(['v' => 'MAX(version_no)'])->where(['page_id' => $page->get('id')])
                ->disableHydration()->first();
            $row = $table->newEmptyEntity();
            $row->patch($values + [
                'page_id' => $page->get('id'),
                'version_no' => (int)($max['v'] ?? 0) + 1,
                'published_by' => $actor->staffUserId(),
                'published_at' => DateTime::now(),
            ], ['guard' => false]);
            $row = $table->saveOrFail($row);
            if (is_array($values['content'] ?? null)) {
                $ids = $this->mediaIds($values['content']);
                if (is_int($values['featured_media_id'] ?? null)) {
                    $ids[] = $values['featured_media_id'];
                }
                $this->usage->record(MediaUsage::PAGE_VERSION, (int)$row->get('id'), $ids);
            }

            return $row;
        };

        return $table->getConnection()->transactional($insert);
    }

    /**
     * Redirect from the old address when a page moved, take over the new path, refresh menus.
     *
     * @param \Cake\Datasource\EntityInterface $page Page.
     * @param \Cake\Datasource\EntityInterface|null $before Live version before.
     * @param \Cake\Datasource\EntityInterface $version New version.
     * @return void
     */
    private function afterVersion(EntityInterface $page, ?EntityInterface $before, EntityInterface $version): void
    {
        $slug = $version->get('slug');
        if (!$page->get('is_home') && is_string($slug)) {
            $to = '/pages/' . $slug;
            $oldSlug = $before?->get('slug');
            $wasLive = $before !== null && $before->get('source') !== 'unpublish';
            if ($wasLive && is_string($oldSlug) && $oldSlug !== $slug) {
                $this->redirects->pageMoved((int)$page->get('id'), '/pages/' . $oldSlug, $to);
            } else {
                $this->redirects->pathTaken($to);
            }
        }
        MenuCache::clear();
    }

    /**
     * @param \App\Auth\Actor $actor Actor.
     * @param \Cake\Datasource\EntityInterface $row Page.
     * @param \Cake\Datasource\EntityInterface $version Version.
     * @return void
     */
    private function copyIntoDraft(Actor $actor, EntityInterface $row, EntityInterface $version): void
    {
        if ($version->get('source') === 'unpublish') {
            throw ApiException::validation([
                'version' => ['This version only took the page offline; there is nothing to load.'],
            ]);
        }
        $slug = $row->get('is_home') ? null : $version->get('slug');
        if (is_string($slug) && $this->slugTaken($slug, (int)$row->get('id'))) {
            $slug = $row->get('slug');
        }
        $row->patch([
            'title' => $version->get('title'),
            'slug' => $slug,
            'template' => PageTemplates::valid($version->get('template'))
                ? $version->get('template')
                : PageTemplates::DEFAULT,
            'seo_title' => $version->get('seo_title'),
            'seo_description' => $version->get('seo_description'),
            'noindex' => (bool)$version->get('noindex'),
            'featured_media_id' => $version->get('featured_media_id'),
            'content' => PageContent::resolve($version->get('content'), $this->widgets),
            'revision' => (int)$row->get('revision') + 1,
            'updated_by' => $actor->staffUserId(),
        ], ['guard' => false]);
        self::pages()->saveOrFail($row);
        $this->usage->record(MediaUsage::PAGE_DRAFT, (int)$row->get('id'), $this->draftMediaIds($row));
    }

    /**
     * List / editor summaries.
     *
     * @param list<\Cake\Datasource\EntityInterface> $rows Pages.
     * @return array<int, array<string, mixed>>
     */
    private function summaries(array $rows): array
    {
        $ids = array_map(fn(EntityInterface $r): int => (int)$r->get('id'), $rows);
        $states = MediaUsage::versionStates($ids);
        $versions = [];
        if ($ids !== []) {
            foreach (self::versionsTable()->find()->where(['page_id IN' => $ids])->all() as $v) {
                $versions[(int)$v->get('page_id')][(int)$v->get('version_no')] = $v;
            }
        }
        $out = [];
        foreach ($rows as $row) {
            $id = (int)$row->get('id');
            $live = null;
            $scheduled = [];
            foreach ($states[$id] ?? [] as $no => $state) {
                if ($state === 'live') {
                    $live = $versions[$id][$no] ?? null;
                } elseif ($state === 'scheduled') {
                    $scheduled[] = [
                        'version' => $no,
                        'go_live_at' => $versions[$id][$no]->get('go_live_at')?->toIso8601String(),
                    ];
                }
            }
            usort(
                $scheduled,
                fn(array $a, array $b): int => strcmp((string)$a['go_live_at'], (string)$b['go_live_at']),
            );
            $published = $live !== null && $live->get('source') !== 'unpublish';
            $hasChanges = $published && !self::sameAsDraft($row, $live, $this->widgets);
            $state = match (true) {
                $row->get('status') === 'archived' => 'archived',
                $published && $hasChanges => 'changes',
                $published => 'published',
                $scheduled !== [] => 'scheduled',
                default => 'draft',
            };
            $out[$id] = [
                'uuid' => (string)$row->get('uuid'),
                'is_home' => (bool)$row->get('is_home'),
                'title' => (string)$row->get('title'),
                'slug' => $row->get('slug'),
                'status' => (string)$row->get('status'),
                'state' => $state,
                'archive_action' => $row->get('archive_action'),
                'archive_redirect' => $row->get('archive_redirect'),
                'url' => $row->get('is_home')
                    ? '/'
                    : (is_string($row->get('slug')) ? '/pages/' . $row->get('slug') : null),
                'live' => $published ? [
                    'version' => (int)$live->get('version_no'),
                    'title' => (string)$live->get('title'),
                    'slug' => $live->get('slug'),
                    'url' => $row->get('is_home') ? '/' : '/pages/' . $live->get('slug'),
                    'go_live_at' => $live->get('go_live_at')?->toIso8601String(),
                ] : null,
                'scheduled' => $scheduled,
                'has_changes' => $hasChanges,
                'modified' => $row->get('modified')?->toIso8601String(),
            ];
        }

        return $out;
    }

    /**
     * @param \Cake\Datasource\EntityInterface $page Page.
     * @param \Cake\Datasource\EntityInterface $version Version.
     * @return array<string, mixed>
     */
    private function presentVersion(EntityInterface $page, EntityInterface $version): array
    {
        return [
            'uuid' => (string)$page->get('uuid'),
            'is_home' => (bool)$page->get('is_home'),
            'title' => (string)$version->get('title'),
            'slug' => $version->get('slug'),
            'template' => PageTemplates::valid($version->get('template'))
                ? (string)$version->get('template')
                : PageTemplates::DEFAULT,
            'seo_title' => (string)($version->get('seo_title') ?? ''),
            'seo_description' => (string)($version->get('seo_description') ?? ''),
            'noindex' => (bool)$version->get('noindex'),
            'featured_media_id' => $version->get('featured_media_id') === null
                ? null
                : (int)$version->get('featured_media_id'),
            'content' => PageContent::resolve($version->get('content'), $this->widgets),
            'version' => (int)$version->get('version_no'),
        ];
    }

    /**
     * The version visitors see now: latest passed go-live time, not cancelled.
     *
     * @param int $pageId Page id.
     * @return \Cake\Datasource\EntityInterface|null
     */
    private function liveVersionRow(int $pageId): ?EntityInterface
    {
        $row = self::versionsTable()->find()
            ->where(['page_id' => $pageId, 'cancelled_at IS' => null, 'go_live_at <=' => DateTime::now()])
            ->orderBy(['go_live_at' => 'DESC', 'version_no' => 'DESC'])
            ->first();

        return $row instanceof EntityInterface ? $row : null;
    }

    /**
     * @param int $pageId Page id.
     * @param int $versionNo Version.
     * @return \Cake\Datasource\EntityInterface
     */
    private function versionRow(int $pageId, int $versionNo): EntityInterface
    {
        $row = self::versionsTable()->find()->where(['page_id' => $pageId, 'version_no' => $versionNo])->first();
        if (!$row instanceof EntityInterface) {
            throw new ApiException(ErrorCode::NOT_FOUND, 'Version not found.', 404);
        }

        return $row;
    }

    /**
     * @param mixed $value null/'' = now; 'YYYY-MM-DDTHH:MM' in the store time zone; ISO 8601.
     * @return \Cake\I18n\DateTime
     */
    private function goLiveAt(mixed $value): DateTime
    {
        $now = DateTime::now();
        if ($value === null || $value === '') {
            return $now;
        }
        $error = ApiException::validation([
            'go_live_at' => ['Choose a date and time in the future (at most a year ahead).'],
        ]);
        if (!is_string($value) || strlen($value) > 40) {
            throw $error;
        }
        try {
            if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value)) {
                $zone = new DateTimeZone((string)$this->settings->get('regional', 'timezone'));
                $when = new DateTime($value, $zone);
            } elseif (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:\d{2})$/', $value)) {
                $when = new DateTime($value);
            } else {
                throw $error;
            }
        } catch (ApiException $e) {
            throw $e;
        } catch (Throwable) {
            throw $error;
        }
        $when = $when->setTimezone(new DateTimeZone('UTC'));
        if ($when <= $now || $when > $now->addYears(1)) {
            throw $error;
        }

        return $when;
    }

    /**
     * @param string $slug Slug.
     * @param int|null $exceptId Page to ignore.
     * @return bool
     */
    private function slugTaken(string $slug, ?int $exceptId): bool
    {
        $query = self::pages()->find()->where(['slug' => $slug]);
        if ($exceptId !== null) {
            $query->where(['id !=' => $exceptId]);
        }

        return $query->count() > 0;
    }

    /**
     * Whether another page's LIVE version answers at this address.
     *
     * @param string $slug Slug.
     * @param int $exceptId This page.
     * @return bool
     */
    private function liveSlugTaken(string $slug, int $exceptId): bool
    {
        $found = $this->publicBySlug($slug);
        if ($found === null) {
            return false;
        }
        if ($found['state'] !== 'live') {
            // An archived page's old address: the new page takes it over.
            return false;
        }

        return ($found['page']['uuid'] ?? null) !== (string)self::pages()->get($exceptId)->get('uuid');
    }

    /**
     * @param string $base Wanted slug.
     * @return string A slug no page uses.
     */
    private function freeSlug(string $base): string
    {
        $base = $base === '' ? 'page' : substr($base, 0, 100);
        $slug = $base;
        $i = 2;
        while ($this->slugTaken($slug, null)) {
            $slug = $base . '-' . $i;
            $i++;
        }

        return $slug;
    }

    /**
     * A page title: 1–120 characters on one line.
     *
     * @param mixed $title Title.
     * @return bool
     */
    private static function validTitle(mixed $title): bool
    {
        return is_string($title) && trim($title) !== '' && mb_strlen(trim($title)) <= 120
            && !preg_match('/[\x00-\x1F\x7F]/', $title);
    }

    /**
     * @param string $title Title.
     * @return string
     */
    public static function slugify(string $title): string
    {
        $slug = strtolower(Text::slug(trim($title), '-'));
        $slug = (string)preg_replace('/[^a-z0-9-]+/', '', $slug);
        $slug = trim((string)preg_replace('/-+/', '-', $slug), '-');

        return substr($slug, 0, 100);
    }

    /**
     * @return array<string, mixed> The home page's first content: the current hero and products.
     */
    private function homeSeed(): array
    {
        $hero = $this->designs->live()['layout_settings']['hero'] ?? [];
        $sections = [];
        if (($hero['enabled'] ?? true) !== false) {
            $link = is_string($hero['button_link'] ?? null) && $hero['button_link'] !== ''
                ? ['kind' => 'url', 'url' => (string)$hero['button_link']]
                : ['kind' => 'home'];
            $sections[] = self::section([[
                'id' => self::newId('w'),
                'type' => 'hero',
                'settings' => [
                    'slides' => [[
                        'image' => null,
                        'heading' => mb_substr((string)($hero['heading'] ?? 'Welcome to our store'), 0, 100),
                        'text' => mb_substr((string)($hero['text'] ?? ''), 0, 300),
                        'button_label' => mb_substr((string)($hero['button_label'] ?? 'Shop now'), 0, 40),
                        'button_link' => $link,
                        'button2_label' => '',
                        'button2_link' => ['kind' => 'none'],
                        'align' => ($hero['alignment'] ?? 'start') === 'center' ? 'center' : 'start',
                    ]],
                ],
                'hidden_on' => [],
            ]], 'full', 'none');
        }
        $sections[] = self::section([[
            'id' => self::newId('w'),
            'type' => 'product_highlights',
            'settings' => [],
            'hidden_on' => [],
        ]], 'contained', 'm');
        [$errors, $clean] = PageContent::validate(
            ['schema' => PageContent::SCHEMA, 'sections' => $sections],
            $this->widgets,
            FieldContext::permissive(),
        );

        return $errors === [] ? $clean : PageContent::empty();
    }

    /**
     * @param list<array<string, mixed>> $widgets Widgets.
     * @param string $width contained|full
     * @param string $padding none|s|m|l
     * @return array<string, mixed>
     */
    private static function section(array $widgets, string $width, string $padding): array
    {
        return [
            'id' => self::newId('s'),
            'settings' => ['width' => $width, 'padding' => $padding],
            'hidden_on' => [],
            'columns' => [[
                'id' => self::newId('c'),
                'width' => ['phone' => 12, 'tablet' => 12, 'desktop' => 12],
                'widgets' => $widgets,
            ]],
        ];
    }

    /**
     * @param string $prefix s|c|w
     * @return string
     */
    private static function newId(string $prefix): string
    {
        return $prefix . '_' . bin2hex(random_bytes(5));
    }

    /**
     * New ids for every section, column and widget (duplicating a page).
     *
     * @param array<string, mixed> $content Content.
     * @return array<string, mixed>
     */
    private static function renewIds(array $content): array
    {
        foreach ($content['sections'] as $s => $section) {
            $content['sections'][$s]['id'] = self::newId('s');
            foreach ($section['columns'] as $c => $column) {
                $content['sections'][$s]['columns'][$c]['id'] = self::newId('c');
                foreach ($column['widgets'] as $w => $widget) {
                    $content['sections'][$s]['columns'][$c]['widgets'][$w]['id'] = self::newId('w');
                }
            }
        }

        return $content;
    }

    /**
     * @param array<string, mixed> $content Content.
     * @return list<int>
     */
    private function mediaIds(array $content): array
    {
        return PageContent::references($content, $this->widgets)['media'];
    }

    /**
     * @param \Cake\Datasource\EntityInterface $row Page.
     * @return list<int>
     */
    private function draftMediaIds(EntityInterface $row): array
    {
        $ids = $this->mediaIds(PageContent::resolve($row->get('content'), $this->widgets));
        if ($row->get('featured_media_id') !== null) {
            $ids[] = (int)$row->get('featured_media_id');
        }

        return $ids;
    }

    /**
     * @param \Cake\Datasource\EntityInterface $row Page (draft).
     * @param \Cake\Datasource\EntityInterface $live Live version.
     * @param \App\Cms\Widgets\WidgetRegistry $widgets Widgets.
     * @return bool
     */
    private static function sameAsDraft(EntityInterface $row, EntityInterface $live, WidgetRegistry $widgets): bool
    {
        foreach (['title', 'slug', 'template', 'seo_title', 'seo_description', 'featured_media_id'] as $field) {
            if ((string)$row->get($field) !== (string)$live->get($field)) {
                return false;
            }
        }
        if ((bool)$row->get('noindex') !== (bool)$live->get('noindex')) {
            return false;
        }

        return json_encode(PageContent::resolve($row->get('content'), $widgets))
            === json_encode(PageContent::resolve($live->get('content'), $widgets));
    }

    /**
     * @param \Cake\Datasource\EntityInterface $row Page.
     * @return void
     */
    private function assertEditable(EntityInterface $row): void
    {
        if ($row->get('status') === 'archived') {
            throw new ApiException(ErrorCode::CONFLICT, 'This page is archived. Restore it to change it.', 409);
        }
    }

    /**
     * @param string $uuid Uuid.
     * @return \Cake\Datasource\EntityInterface
     */
    private function row(string $uuid): EntityInterface
    {
        $row = preg_match('/^[0-9a-f-]{36}$/', $uuid) ? self::pages()->find()->where(['uuid' => $uuid])->first() : null;
        if (!$row instanceof EntityInterface) {
            throw new ApiException(ErrorCode::NOT_FOUND, 'Page not found.', 404);
        }

        return $row;
    }

    /**
     * @return array<int, string>
     */
    private function staffNames(): array
    {
        return array_map('strval', TableRegistry::getTableLocator()->get('StaffUsers')
            ->find('list', keyField: 'id', valueField: 'name')->toArray());
    }

    /**
     * @param mixed $revision Revision from the client.
     * @param int $current Current revision.
     * @return void
     */
    private static function checkRevision(mixed $revision, int $current): void
    {
        if (!is_int($revision) || $revision < 0) {
            throw ApiException::validation(['revision' => ['Send the draft revision you are editing.']]);
        }
        if ($revision !== $current) {
            throw self::stale();
        }
    }

    /**
     * @return \App\Error\ApiException
     */
    private static function stale(): ApiException
    {
        return new ApiException(
            ErrorCode::CONFLICT,
            'Someone else changed this page. Reload to see their changes.',
            409,
            ['reason' => 'stale_revision'],
        );
    }

    /**
     * @param mixed $note Note.
     * @return string|null
     */
    private static function validNote(mixed $note): ?string
    {
        if ($note === null || $note === '') {
            return null;
        }
        if (!is_string($note) || mb_strlen(trim($note)) > 255 || preg_match('/[\x00-\x1F\x7F]/', $note)) {
            throw ApiException::validation(['note' => ['Use at most 255 characters on one line.']]);
        }

        return trim($note);
    }

    /**
     * @return \Cake\ORM\Table
     */
    private static function pages(): Table
    {
        return TableRegistry::getTableLocator()->get('Pages');
    }

    /**
     * @return \Cake\ORM\Table
     */
    private static function versionsTable(): Table
    {
        return TableRegistry::getTableLocator()->get('PageVersions');
    }
}
