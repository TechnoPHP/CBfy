<?php
declare(strict_types=1);

namespace App\Storage;

use Aws\S3\S3Client;
use InvalidArgumentException;
use SensitiveParameter;

/**
 * Media storage for ONE store in the store's OWN S3 bucket (Phase 05 Addendum A, decision P5-D8;
 * replaces the Phase 04 platform bucket, P4-D2).
 *
 * - Bucket, region, folder, CDN and the AWS keys are the store's media-storage integration
 *   settings (keys encrypted, write-only). TenantStorageFactory builds this class from them.
 * - Every key is "<folder>/<relative path>". Relative paths are validated (no "..", no absolute or
 *   backslash paths, no control characters), so nothing is written outside the folder.
 */
class TenantStorage
{
    private const SEGMENT = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,127}$/';

    /**
     * @param \Aws\S3\S3Client $client S3 client.
     * @param string $bucket Bucket.
     * @param string $folder Folder inside the bucket ('' = bucket root), e.g. the store uuid.
     * @param string|null $cdnUrl Public CDN base URL, if any.
     */
    public function __construct(
        private readonly S3Client $client,
        private readonly string $bucket,
        private readonly string $folder,
        private readonly ?string $cdnUrl = null,
    ) {
        if ($folder !== '' && !self::validFolder($folder)) {
            throw new InvalidArgumentException('Invalid storage folder.');
        }
    }

    /**
     * Storage from the store's media-storage settings and decrypted keys.
     *
     * @param array<string, mixed> $settings Validated settings (bucket, region, folder, cdn_url).
     * @param array<string, string> $secrets access_key_id, secret_access_key.
     * @return self
     */
    public static function fromSettings(array $settings, #[SensitiveParameter] array $secrets): self
    {
        $client = new S3Client([
            'region' => (string)$settings['region'],
            'version' => '2006-03-01',
            'credentials' => [
                'key' => (string)($secrets['access_key_id'] ?? ''),
                'secret' => (string)($secrets['secret_access_key'] ?? ''),
            ],
        ]);
        $cdn = is_string($settings['cdn_url'] ?? null) && $settings['cdn_url'] !== ''
            ? rtrim($settings['cdn_url'], '/')
            : null;

        return new self($client, (string)$settings['bucket'], trim((string)($settings['folder'] ?? ''), '/'), $cdn);
    }

    /**
     * @param string $folder Folder ("a/b", no leading/trailing slash).
     * @return bool
     */
    public static function validFolder(string $folder): bool
    {
        if (strlen($folder) > 200) {
            return false;
        }
        foreach (explode('/', $folder) as $segment) {
            if (!preg_match(self::SEGMENT, $segment) || $segment === '..' || $segment === '.') {
                return false;
            }
        }

        return true;
    }

    /**
     * @return string The folder with a trailing slash, e.g. "0f3c…/" ('' for the bucket root).
     */
    public function prefix(): string
    {
        return $this->folder === '' ? '' : $this->folder . '/';
    }

    /**
     * Full object key for a path relative to the store's folder.
     *
     * @param string $path e.g. "products/123/main.webp"
     * @return string
     * @throws \InvalidArgumentException For any path that could leave the store's folder.
     */
    public function key(string $path): string
    {
        $control = preg_match('/[\x00-\x1F\x7F]/', $path) === 1;
        if ($path === '' || strlen($path) > 900 || str_contains($path, '\\') || $control) {
            throw new InvalidArgumentException('Invalid storage path.');
        }
        foreach (explode('/', $path) as $segment) {
            if (!preg_match(self::SEGMENT, $segment) || $segment === '..' || $segment === '.') {
                throw new InvalidArgumentException('Invalid storage path.');
            }
        }

        return $this->prefix() . $path;
    }

    /**
     * @param string $path Relative path.
     * @param string $body Content.
     * @param string $contentType MIME type.
     * @return void
     */
    public function put(string $path, string $body, string $contentType): void
    {
        $this->client->putObject([
            'Bucket' => $this->bucket,
            'Key' => $this->key($path),
            'Body' => $body,
            'ContentType' => $contentType,
        ]);
    }

    /**
     * @param string $path Relative path.
     * @return string
     */
    public function get(string $path): string
    {
        $result = $this->client->getObject(['Bucket' => $this->bucket, 'Key' => $this->key($path)]);

        return (string)$result['Body'];
    }

    /**
     * @param string $path Relative path.
     * @return void
     */
    public function delete(string $path): void
    {
        $this->client->deleteObject(['Bucket' => $this->bucket, 'Key' => $this->key($path)]);
    }

    /**
     * Public CDN URL when configured, otherwise a short-lived signed URL.
     *
     * @param string $path Relative path.
     * @param int $ttl Signed URL lifetime in seconds.
     * @return string
     */
    public function url(string $path, int $ttl = 900): string
    {
        $key = $this->key($path);
        if ($this->cdnUrl !== null) {
            return $this->cdnUrl . '/' . implode('/', array_map('rawurlencode', explode('/', $key)));
        }
        $command = $this->client->getCommand('GetObject', ['Bucket' => $this->bucket, 'Key' => $key]);

        return (string)$this->client->createPresignedRequest($command, '+' . $ttl . ' seconds')->getUri();
    }
}
