<?php
declare(strict_types=1);

namespace App\Storefront\Design;

use App\Auth\Actor;
use App\Auth\AuditLogger;
use App\Cms\MediaUsage;
use App\Error\ApiException;
use App\Error\ErrorCode;
use App\Settings\Integration\IntegrationCatalog;
use App\Settings\Integration\IntegrationService;
use App\Storage\TenantStorage;
use App\Storage\TenantStorageFactory;
use App\Tenancy\TenantContextHolder;
use Cake\Datasource\EntityInterface;
use Cake\I18n\DateTime;
use Cake\Log\Log;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use finfo;
use Psr\Http\Message\UploadedFileInterface;
use Throwable;

/**
 * The store's images: logo and favicon for the storefront design (Phase 05, decision P5-D4) and,
 * from Phase 06 (P6-D3), the media library (kind `image`) used by pages and widgets.
 *
 * - Stored through TenantStorage in the STORE's own S3 bucket and folder (Addendum A, P5-D8),
 *   under "storefront/assets/" with a random name; the database keeps the path relative to the
 *   folder. Uploads are blocked (409) until media storage is set up (P5-D9).
 * - Size and type limits come from the store's media storage settings (Phase 04): at most
 *   max_upload_mb, only the allowed types (jpg, png, webp, gif; never SVG).
 * - The real type is read from the file content (finfo + getimagesize), never from the file
 *   name or the browser's content type.
 * - An image used by the design draft or by any published design version can't be deleted
 *   (rollback needs it). Pages (Phase 06, P6-D11): an image used by a page draft, a live or a
 *   scheduled page version can't be deleted; one used only by old page versions can, after the
 *   admin confirms.
 */
final class StorefrontAssetService
{
    public const KINDS = ['logo', 'favicon', 'image'];

    /** Kinds the Phase 05 design endpoints list. */
    public const DESIGN_KINDS = ['logo', 'favicon'];

    public const MAX_DIMENSION = 4000;

    public const MIN_FAVICON = 32;

    private const TYPES = [
        'image/jpeg' => ['jpg', IMAGETYPE_JPEG],
        'image/png' => ['png', IMAGETYPE_PNG],
        'image/webp' => ['webp', IMAGETYPE_WEBP],
        'image/gif' => ['gif', IMAGETYPE_GIF],
    ];

    /**
     * @param \App\Storage\TenantStorageFactory $storage Storage factory.
     * @param \App\Settings\Integration\IntegrationService $integrations Integrations (storage limits).
     * @param \App\Storefront\Design\DesignCatalog $catalog Catalog (to find which settings hold assets).
     * @param \App\Auth\AuditLogger $audit Audit.
     */
    public function __construct(
        private readonly TenantStorageFactory $storage,
        private readonly IntegrationService $integrations,
        private readonly DesignCatalog $catalog,
        private readonly AuditLogger $audit,
        private readonly MediaUsage $usage = new MediaUsage(),
    ) {
    }

    /**
     * Logo and favicon images (the Phase 05 design screen).
     *
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        $storage = $this->storage();
        $used = $this->usedIds();
        $out = [];
        $rows = self::table()->find()->where(['kind IN' => self::DESIGN_KINDS])->orderBy(['id' => 'DESC'])->all();
        foreach ($rows as $row) {
            $out[] = $this->present($row, $storage, $used);
        }

        return $out;
    }

    /**
     * The media library (Phase 06): every image, newest first, with where it is used.
     *
     * @param int $page Page.
     * @param int $perPage Per page.
     * @param string|null $search Search in file name, title and alt text.
     * @param string|null $kind Only this kind.
     * @return array{0: list<array<string, mixed>>, 1: int}
     */
    public function library(int $page, int $perPage, ?string $search = null, ?string $kind = null): array
    {
        $query = self::table()->find()->orderBy(['id' => 'DESC']);
        if ($kind !== null && in_array($kind, self::KINDS, true)) {
            $query->where(['kind' => $kind]);
        }
        $search = $search === null ? '' : trim($search);
        if ($search !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_substr($search, 0, 100)) . '%';
            $query->where(['OR' => [
                'original_name LIKE' => $like,
                'title LIKE' => $like,
                'alt_text LIKE' => $like,
            ]]);
        }
        $total = $query->count();
        $rows = $query->limit($perPage)->page($page)->all()->toList();
        $storage = $this->storage();
        $used = $this->usedIds();
        $pageUse = $this->usage->usageFor(
            array_values(array_map(fn(EntityInterface $r): int => (int)$r->get('id'), $rows)),
        );
        $out = [];
        foreach ($rows as $row) {
            $id = (int)$row->get('id');
            $out[] = $this->present($row, $storage, $used) + [
                'used_in' => self::describeUse(in_array($id, $used, true), $pageUse[$id] ?? []),
            ];
        }

        return [$out, $total];
    }

    /**
     * One image with where it is used.
     *
     * @param int $id Id.
     * @return array<string, mixed>
     */
    public function get(int $id): array
    {
        $row = $this->row($id);
        $used = $this->usedIds();

        return $this->present($row, $this->storage(), $used) + [
            'used_in' => self::describeUse(in_array($id, $used, true), $this->usage->usage($id)),
        ];
    }

    /**
     * Change an image's alt text and title.
     *
     * @param \App\Auth\Actor $actor Actor.
     * @param int $id Id.
     * @param array<string, mixed> $data alt_text?, title?
     * @return array<string, mixed>
     */
    public function update(Actor $actor, int $id, array $data): array
    {
        $row = $this->row($id);
        $errors = [];
        $changes = [];
        foreach (['alt_text' => 255, 'title' => 120] as $field => $max) {
            if (!array_key_exists($field, $data)) {
                continue;
            }
            $value = $data[$field];
            if ($value !== null && !is_string($value)) {
                $errors[$field] = ['Enter text.'];
                continue;
            }
            $value = $value === null ? '' : trim($value);
            if (mb_strlen($value) > $max || preg_match('/[\x00-\x1F\x7F]/', $value)) {
                $errors[$field] = ["Use at most {$max} characters on one line."];
                continue;
            }
            $changes[$field] = $value === '' ? null : $value;
        }
        if ($errors !== []) {
            throw ApiException::validation($errors);
        }
        if ($changes !== []) {
            $row->patch($changes, ['guard' => false]);
            self::table()->saveOrFail($row);
            $this->audit->record($actor, 'media.updated', 'storefront_asset', $id, ['fields' => array_keys($changes)]);
        }

        return $this->get($id);
    }

    /**
     * What a storefront page needs to show images: URL, alt text and size.
     *
     * @param list<int> $ids Ids.
     * @return array<int, array{url: string, alt: string, width: int, height: int}>
     */
    public function info(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, 'is_int')));
        if ($ids === []) {
            return [];
        }
        $storage = $this->storage();
        if ($storage === null) {
            return [];
        }
        $out = [];
        foreach (self::table()->find()->where(['id IN' => $ids])->all() as $row) {
            try {
                $url = $storage->url((string)$row->get('path'));
            } catch (Throwable $e) {
                Log::warning('Could not build a media URL.', ['asset' => $row->get('id'), 'error' => $e::class]);
                continue;
            }
            $out[(int)$row->get('id')] = [
                'url' => $url,
                'alt' => (string)($row->get('alt_text') ?? ''),
                'width' => (int)$row->get('width'),
                'height' => (int)$row->get('height'),
            ];
        }

        return $out;
    }

    /**
     * Kind of a media id (null when it doesn't exist), for validating references.
     *
     * @return callable(int): ?string
     */
    public function kindLookup(): callable
    {
        $kinds = null;

        return function (int $id) use (&$kinds): ?string {
            $kinds ??= self::table()->find('list', keyField: 'id', valueField: 'kind')->toArray();

            return isset($kinds[$id]) ? (string)$kinds[$id] : null;
        };
    }

    /**
     * Whether uploads are possible (the store's media storage is set up).
     *
     * @return bool
     */
    public function ready(): bool
    {
        return $this->storage() !== null;
    }

    /**
     * Public URLs of the given assets (for rendering the storefront).
     *
     * @param list<int> $ids Ids.
     * @return array<int, string> id => URL
     */
    public function urls(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $storage = $this->storage();
        if ($storage === null) {
            return [];
        }
        $out = [];
        foreach (self::table()->find()->where(['id IN' => $ids])->all() as $row) {
            try {
                $out[(int)$row->get('id')] = $storage->url((string)$row->get('path'));
            } catch (Throwable $e) {
                Log::warning('Could not build a storefront asset URL.', [
                    'asset' => $row->get('id'),
                    'error' => $e::class,
                ]);
            }
        }

        return $out;
    }

    /**
     * @param \App\Auth\Actor $actor Actor.
     * @param mixed $kind logo|favicon|image
     * @param mixed $file Uploaded file.
     * @param list<string> $allowedKinds Kinds this endpoint accepts.
     * @param mixed $altText Alt text (media library uploads).
     * @return array<string, mixed>
     */
    public function upload(
        Actor $actor,
        mixed $kind,
        mixed $file,
        array $allowedKinds = self::DESIGN_KINDS,
        mixed $altText = null,
    ): array {
        if (!is_string($kind) || !in_array($kind, $allowedKinds, true)) {
            throw ApiException::validation(['kind' => ['Choose ' . implode(' or ', $allowedKinds) . '.']]);
        }
        if ($altText !== null && (!is_string($altText) || mb_strlen(trim($altText)) > 255)) {
            throw ApiException::validation(['alt_text' => ['Use at most 255 characters.']]);
        }
        if (!$file instanceof UploadedFileInterface || $file->getError() !== UPLOAD_ERR_OK) {
            $message = $file instanceof UploadedFileInterface
                && in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                ? 'The file is too large.'
                : 'Choose an image file to upload.';
            throw ApiException::validation(['file' => [$message]]);
        }
        $storage = $this->storage();
        if ($storage === null) {
            throw new ApiException(
                ErrorCode::MEDIA_STORAGE_NOT_CONFIGURED,
                'Set up media storage first: Settings → Integrations → Media storage.',
                409,
                ['setup' => '/settings/integrations/storage'],
            );
        }
        $limits = $this->limits();
        $maxBytes = $limits['max_mb'] * 1024 * 1024;
        $size = $file->getSize();
        if ($size !== null && $size > $maxBytes) {
            throw ApiException::validation(['file' => ["The file is larger than {$limits['max_mb']} MB."]]);
        }
        $stream = $file->getStream();
        $stream->rewind();
        $body = $stream->read($maxBytes + 1);
        if (strlen($body) > $maxBytes) {
            throw ApiException::validation(['file' => ["The file is larger than {$limits['max_mb']} MB."]]);
        }
        if ($body === '') {
            throw ApiException::validation(['file' => ['The file is empty.']]);
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($body);
        $type = is_string($mime) ? (self::TYPES[$mime] ?? null) : null;
        $info = $type === null ? false : self::imageSize($body);
        if ($type === null || $info === false || $info[2] !== $type[1]) {
            throw ApiException::validation(['file' => ['Upload a JPEG, PNG, WebP or GIF image.']]);
        }
        if (!in_array($type[0], $limits['types'], true)) {
            $allowed = implode(', ', $limits['types']);
            throw ApiException::validation([
                'file' => ["This file type is not allowed by the store's media settings ({$allowed})."],
            ]);
        }
        [$width, $height] = [(int)$info[0], (int)$info[1]];
        $max = self::MAX_DIMENSION;
        if ($width < 1 || $height < 1 || $width > $max || $height > $max) {
            throw ApiException::validation(['file' => ["Use an image of at most {$max} × {$max} pixels."]]);
        }
        $min = self::MIN_FAVICON;
        if ($kind === 'favicon' && ($width !== $height || $width < $min)) {
            throw ApiException::validation([
                'file' => ["A favicon must be square and at least {$min} × {$min} pixels."],
            ]);
        }

        $folder = $kind === 'image' ? 'storefront/media/' : 'storefront/assets/';
        $path = $folder . $kind . '-' . bin2hex(random_bytes(12)) . '.' . $type[0];
        $storage->put($path, $body, (string)$mime);
        $table = self::table();
        $row = $table->saveOrFail($table->newEntity([
            'kind' => $kind,
            'path' => $path,
            'content_type' => (string)$mime,
            'bytes' => strlen($body),
            'width' => $width,
            'height' => $height,
            'sha256' => hash('sha256', $body),
            'original_name' => self::displayName($file->getClientFilename()),
            'alt_text' => is_string($altText) && trim($altText) !== '' ? trim($altText) : null,
            'uploaded_by' => $actor->staffUserId(),
            'created' => DateTime::now(),
        ], ['accessibleFields' => ['*' => true]]));
        $action = $kind === 'image' ? 'media.uploaded' : 'design.asset_uploaded';
        $this->audit->record($actor, $action, 'storefront_asset', (int)$row->get('id'), [
            'kind' => $kind,
            'bytes' => strlen($body),
        ]);

        return $this->present($row, $storage, []);
    }

    /**
     * @param \App\Auth\Actor $actor Actor.
     * @param int $id Asset id.
     * @param bool $confirmOldVersions The admin confirmed deleting an image only old page versions use.
     * @return void
     */
    public function delete(Actor $actor, int $id, bool $confirmOldVersions = false): void
    {
        $row = $this->row($id);
        if (in_array($id, $this->usedIds(), true)) {
            throw new ApiException(
                ErrorCode::CONFLICT,
                'This image is used by the store design (draft or a published version), so it can\'t be deleted.',
                409,
                ['reason' => 'in_use', 'used_in' => self::describeUse(true, [])],
            );
        }
        $uses = $this->usage->usage($id);
        $blocking = array_values(array_filter($uses, fn(array $u): bool => $u['where'] !== 'old'));
        if ($blocking !== []) {
            throw new ApiException(
                ErrorCode::CONFLICT,
                'This image is used by a page, so it can\'t be deleted. Remove it from these pages first.',
                409,
                ['reason' => 'in_use', 'used_in' => self::describeUse(false, $blocking)],
            );
        }
        if ($uses !== [] && !$confirmOldVersions) {
            throw new ApiException(
                ErrorCode::CONFLICT,
                'Only earlier versions of pages use this image. If you delete it, rolling back to those '
                . 'versions shows them without it.',
                409,
                ['reason' => 'old_versions', 'used_in' => self::describeUse(false, $uses)],
            );
        }
        self::table()->deleteOrFail($row);
        $this->usage->forget($id);
        $storage = $this->storage();
        try {
            $storage?->delete((string)$row->get('path'));
        } catch (Throwable $e) {
            Log::warning('Could not delete a storefront asset file.', ['asset' => $id, 'error' => $e::class]);
        }
        $action = $row->get('kind') === 'image' ? 'media.deleted' : 'design.asset_deleted';
        $this->audit->record($actor, $action, 'storefront_asset', $id, ['kind' => $row->get('kind')]);
    }

    /**
     * @param int $id Id.
     * @return \Cake\Datasource\EntityInterface
     */
    private function row(int $id): EntityInterface
    {
        $row = self::table()->find()->where(['id' => $id])->first();
        if (!$row instanceof EntityInterface) {
            throw new ApiException(ErrorCode::NOT_FOUND, 'Image not found.', 404);
        }

        return $row;
    }

    /**
     * @param bool $design Used by the store design.
     * @param list<array{page: string, title: string, where: string, version: int|null}> $pages Page uses.
     * @return list<array<string, mixed>>
     */
    private static function describeUse(bool $design, array $pages): array
    {
        $out = $design ? [['type' => 'design', 'label' => 'Store design', 'where' => 'design']] : [];
        foreach ($pages as $use) {
            $out[] = ['type' => 'page', 'label' => $use['title'], 'page' => $use['page'],
                'where' => $use['where'], 'version' => $use['version']];
        }

        return $out;
    }

    /**
     * Ids referenced by the draft (every layout's settings) or by any published version.
     *
     * @return list<int>
     */
    public function usedIds(): array
    {
        $sets = [];
        $locator = TableRegistry::getTableLocator();
        foreach ($locator->get('DesignDrafts')->find()->select(['layout_settings'])->all() as $row) {
            foreach ((array)$row->get('layout_settings') as $settings) {
                $sets[] = (array)$settings;
            }
        }
        foreach ($locator->get('DesignPublications')->find()->select(['layout_settings'])->all() as $row) {
            $sets[] = (array)$row->get('layout_settings');
        }
        $ids = [];
        foreach ($sets as $settings) {
            foreach ($this->catalog->layouts() as $layout) {
                $ids = array_merge($ids, LayoutSettingsValidator::assetIds($layout->settings, $settings));
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @return array{max_mb: int, types: list<string>}
     */
    private function limits(): array
    {
        $settings = $this->integrations->get(IntegrationCatalog::STORAGE)['settings'];
        $types = array_values(array_intersect(
            array_map('strval', (array)($settings['allowed_types'] ?? [])),
            ['jpg', 'png', 'webp', 'gif'],
        ));

        return [
            'max_mb' => max(1, (int)($settings['max_upload_mb'] ?? 10)),
            'types' => $types,
        ];
    }

    /**
     * @return \App\Storage\TenantStorage|null
     */
    private function storage(): ?TenantStorage
    {
        return $this->storage->forTenant(TenantContextHolder::require()->uuid);
    }

    /**
     * @param \Cake\Datasource\EntityInterface $row Row.
     * @param \App\Storage\TenantStorage|null $storage Storage.
     * @param list<int> $used Ids in use.
     * @return array<string, mixed>
     */
    private function present(EntityInterface $row, ?TenantStorage $storage, array $used): array
    {
        $url = null;
        if ($storage !== null) {
            try {
                $url = $storage->url((string)$row->get('path'));
            } catch (Throwable) {
                $url = null;
            }
        }

        return [
            'id' => (int)$row->get('id'),
            'kind' => (string)$row->get('kind'),
            'url' => $url,
            'content_type' => (string)$row->get('content_type'),
            'bytes' => (int)$row->get('bytes'),
            'width' => (int)$row->get('width'),
            'height' => (int)$row->get('height'),
            'original_name' => (string)$row->get('original_name'),
            'alt_text' => (string)($row->get('alt_text') ?? ''),
            'title' => (string)($row->get('title') ?? ''),
            'in_use' => in_array((int)$row->get('id'), $used, true),
            'created' => $row->get('created')?->toIso8601String(),
        ];
    }

    /**
     * getimagesizefromstring() without its warnings for damaged files (they just fail validation).
     *
     * @param string $body Image bytes.
     * @return array<int|string, mixed>|false
     */
    private static function imageSize(string $body): array|false
    {
        set_error_handler(fn(): bool => true);
        try {
            return getimagesizefromstring($body);
        } finally {
            restore_error_handler();
        }
    }

    /**
     * @param string|null $name Client file name (display only).
     * @return string
     */
    private static function displayName(?string $name): string
    {
        $name = basename(str_replace('\\', '/', (string)$name));
        $name = (string)preg_replace('/[\x00-\x1F\x7F]/', '', $name);

        return mb_substr($name !== '' ? $name : 'image', 0, 255);
    }

    /**
     * @return \Cake\ORM\Table
     */
    private static function table(): Table
    {
        return TableRegistry::getTableLocator()->get('StorefrontAssets');
    }
}
