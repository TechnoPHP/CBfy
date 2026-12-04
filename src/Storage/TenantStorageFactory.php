<?php
declare(strict_types=1);

namespace App\Storage;

use App\Settings\Integration\IntegrationService;

/**
 * Creates TenantStorage for the active store from the store's OWN media-storage settings
 * (Phase 05 Addendum A, decision P5-D8). A class (not a static call) so services can be tested
 * with a storage backed by the AWS SDK MockHandler.
 */
class TenantStorageFactory
{
    /**
     * @param \App\Settings\Integration\IntegrationService $integrations Integrations.
     */
    public function __construct(private readonly IntegrationService $integrations)
    {
    }

    /**
     * @param string $tenantUuid Store uuid (from the trusted tenant context; the integration is read
     *   from that store's own database).
     * @return \App\Storage\TenantStorage|null Null while media storage isn't set up (P5-D9).
     */
    public function forTenant(string $tenantUuid): ?TenantStorage
    {
        $config = $this->integrations->mediaStorage();

        return $config === null ? null : TenantStorage::fromSettings($config['settings'], $config['secrets']);
    }

    /**
     * HTTPS origins images may come from (storefront CSP): the CDN, or the bucket's S3 hosts.
     *
     * @return list<string>
     */
    public function imageOrigins(): array
    {
        $settings = $this->integrations->mediaSettings();
        if ($settings === null) {
            return [];
        }
        $cdn = (string)($settings['cdn_url'] ?? '');
        if ($cdn !== '') {
            $host = parse_url($cdn, PHP_URL_HOST);
            $port = parse_url($cdn, PHP_URL_PORT);

            return is_string($host) ? ['https://' . $host . (is_int($port) ? ':' . $port : '')] : [];
        }
        $bucket = (string)$settings['bucket'];
        $region = (string)$settings['region'];

        return [
            "https://{$bucket}.s3.{$region}.amazonaws.com",
            "https://{$bucket}.s3.amazonaws.com",
            "https://s3.{$region}.amazonaws.com",
        ];
    }
}
