<?php
declare(strict_types=1);

namespace App\Settings\Integration;

use App\Storage\TenantStorage;
use ReflectionClass;
use SensitiveParameter;
use Throwable;

/**
 * Media storage test (Phase 04): write, read back and delete a small object inside the store's
 * own folder of the platform bucket. Uses the server's AWS credentials only.
 */
class StorageTester implements IntegrationTester
{
    /**
     * @param string $tenantUuid Store uuid.
     * @param array<string, mixed> $settings Settings.
     * @param array<string, string> $secrets Secrets (unused).
     * @param string|null $recipient Unused.
     * @return \App\Settings\Integration\TestResult
     */
    public function test(
        string $tenantUuid,
        array $settings,
        #[SensitiveParameter] array $secrets,
        ?string $recipient,
    ): TestResult {
        $storage = $this->storage($tenantUuid);
        if ($storage === null) {
            return TestResult::failed('Storage is not configured on the server. Ask the platform administrator.');
        }
        $path = 'system/connection-test-' . bin2hex(random_bytes(6)) . '.txt';
        $body = 'connection test ' . gmdate('c');
        try {
            $storage->put($path, $body, 'text/plain');
            $read = $storage->get($path);
            $storage->delete($path);
        } catch (Throwable $e) {
            return TestResult::failed('The storage test failed: the bucket could not be written or read ('
                . (new ReflectionClass($e))->getShortName() . ').');
        }
        if ($read !== $body) {
            return TestResult::failed('The storage test failed: the file read back did not match.');
        }

        return TestResult::ok('Wrote, read and deleted a test file in your store folder ' . $storage->prefix() . '.');
    }

    /**
     * Test seam.
     *
     * @param string $tenantUuid Store uuid.
     * @return \App\Storage\TenantStorage|null
     */
    protected function storage(string $tenantUuid): ?TenantStorage
    {
        return TenantStorage::forTenant($tenantUuid);
    }
}
