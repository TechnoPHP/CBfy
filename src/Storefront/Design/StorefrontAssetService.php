<?php
declare(strict_types=1);

namespace App\Storefront\Design;

use App\Auth\Actor;
use App\Auth\AuditLogger;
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
 * Logo and favicon images for the storefront design (Phase 05, decision P5-D4).
 *
 * - Stored through TenantStorage in the STORE's own S3 bucket and folder (Addendum A, P5-D8),
 *   under "storefront/assets/" with a random name; the database keeps the path relative to the
 *   folder. Uploads are blocked (409) until media storage is set up (P5-D9).
 * - Size and type limits come from the store's media storage settings (Phase 04): at most
 *   max_upload_mb, only the allowed types (jpg, png, webp, gif; never SVG).
 * - The real type is read from the file content (finfo + getimagesize), never from the file
 *   name or the browser's content type.
 * - An image used by the draft or by any published version can't be deleted (rollback needs it).
 */
final class StorefrontAssetService
{
    public const KINDS = ['logo', 'favicon'];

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
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        $storage = $this->storage();
        $used = $this->usedIds();
        $out = [];
        foreach (self::table()->find()->orderBy(['id' => 'DESC'])->all() as $row) {
            $out[] = $this->present($row, $storage, $used);
        }

        return $out;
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
     * @param mixed $kind logo|favicon
     * @param mixed $file Uploaded file.
     * @return array<string, mixed>
     */
    public function upload(Actor $actor, mixed $kind, mixed $file): array
    {
        if (!is_string($kind) || !in_array($kind, self::KINDS, true)) {
            throw ApiException::validation(['kind' => ['Choose logo or favicon.']]);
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

        $path = 'storefront/assets/' . $kind . '-' . bin2hex(random_bytes(12)) . '.' . $type[0];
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
            'uploaded_by' => $actor->staffUserId(),
            'created' => DateTime::now(),
        ], ['accessibleFields' => ['*' => true]]));
        $this->audit->record($actor, 'design.asset_uploaded', 'storefront_asset', (int)$row->get('id'), [
            'kind' => $kind,
            'bytes' => strlen($body),
        ]);

        return $this->present($row, $storage, []);
    }

    /**
     * @param \App\Auth\Actor $actor Actor.
     * @param int $id Asset id.
     * @return void
     */
    public function delete(Actor $actor, int $id): void
    {
        $row = self::table()->find()->where(['id' => $id])->first();
        if (!$row instanceof EntityInterface) {
            throw new ApiException(ErrorCode::NOT_FOUND, 'Image not found.', 404);
        }
        if (in_array($id, $this->usedIds(), true)) {
            throw new ApiException(
                ErrorCode::CONFLICT,
                'This image is used by the draft or a published version, so it can\'t be deleted.',
                409,
            );
        }
        self::table()->deleteOrFail($row);
        $storage = $this->storage();
        try {
            $storage?->delete((string)$row->get('path'));
        } catch (Throwable $e) {
            Log::warning('Could not delete a storefront asset file.', ['asset' => $id, 'error' => $e::class]);
        }
        $this->audit->record($actor, 'design.asset_deleted', 'storefront_asset', $id, ['kind' => $row->get('kind')]);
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
