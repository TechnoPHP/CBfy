<?php
declare(strict_types=1);

namespace App\Storage;

use Aws\S3\S3Client;
use Cake\Core\Configure;
use InvalidArgumentException;

/**
 * Server-side media storage for ONE store (Phase 04, decisions P4-D2/P4-D3).
 *
 * - One platform bucket (server configuration `Storage.s3`); every key is
 *   "<store uuid>/<relative path>". The uuid comes from the trusted tenant context, never from a
 *   request, and relative paths are validated (no "..", no absolute or backslash paths, no
 *   control characters), so a store can never read or write outside its own folder.
 * - AWS credentials are the server's (IAM role or AWS_ACCESS_KEY_ID / AWS_SECRET_ACCESS_KEY);
 *   store settings never hold AWS secrets.
 * - Phase 04 uses it for the connection test; product images (Phase 07) build on it.
 */
class TenantStorage
{
    private const SEGMENT = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,127}$/';

    /**
     * @param \Aws\S3\S3Client $client S3 client.
     * @param string $bucket Platform bucket.
     * @param string $tenantUuid Store uuid (trusted).
     * @param string|null $cdnUrl Public CDN base URL, if any.
     */
    public function __construct(
        private readonly S3Client $client,
        private readonly string $bucket,
        private readonly string $tenantUuid,
        private readonly ?string $cdnUrl = null,
    ) {
        if (!preg_match('/^[A-Za-z0-9-]{1,50}$/', $tenantUuid)) {
            throw new InvalidArgumentException('Invalid store uuid for storage.');
        }
    }

    /**
     * @return array{bucket: string|null, region: string, cdn_url: string|null}
     */
    public static function platformConfig(): array
    {
        $bucket = Configure::read('Storage.s3.bucket');
        $cdn = Configure::read('Storage.s3.cdnUrl');

        return [
            'bucket' => is_string($bucket) && $bucket !== '' ? $bucket : null,
            'region' => (string)Configure::read('Storage.s3.region', 'us-east-1'),
            'cdn_url' => is_string($cdn) && $cdn !== '' ? rtrim($cdn, '/') : null,
        ];
    }

    /**
     * @param string $tenantUuid Store uuid (from TenantContextHolder).
     * @return self|null Null when no platform bucket is configured.
     */
    public static function forTenant(string $tenantUuid): ?self
    {
        $config = self::platformConfig();
        if ($config['bucket'] === null) {
            return null;
        }
        $options = ['region' => $config['region'], 'version' => '2006-03-01'];
        $key = Configure::read('Storage.s3.key');
        $secret = Configure::read('Storage.s3.secret');
        if (is_string($key) && $key !== '' && is_string($secret) && $secret !== '') {
            $options['credentials'] = ['key' => $key, 'secret' => $secret];
        }

        return new self(new S3Client($options), $config['bucket'], $tenantUuid, $config['cdn_url']);
    }

    /**
     * @return string The store's folder, e.g. "0f3c…/".
     */
    public function prefix(): string
    {
        return $this->tenantUuid . '/';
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
