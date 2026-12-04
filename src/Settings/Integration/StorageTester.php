<?php
declare(strict_types=1);

namespace App\Settings\Integration;

use App\Storage\TenantStorage;
use Aws\Exception\AwsException;
use SensitiveParameter;
use Throwable;

/**
 * Media storage test (Phase 05 Addendum A, P5-D8): with the STORE's own bucket, region, folder
 * and keys, write, read back and delete a small object in the configured folder. Reports a safe
 * message (never the keys, never raw AWS responses).
 */
class StorageTester implements IntegrationTester
{
    /**
     * @param string $tenantUuid Store uuid.
     * @param array<string, mixed> $settings Settings (bucket, region, folder, cdn_url, …).
     * @param array<string, string> $secrets access_key_id, secret_access_key.
     * @param string|null $recipient Unused.
     * @return \App\Settings\Integration\TestResult
     */
    public function test(
        string $tenantUuid,
        array $settings,
        #[SensitiveParameter] array $secrets,
        ?string $recipient,
    ): TestResult {
        try {
            $storage = $this->storage($settings, $secrets);
        } catch (Throwable) {
            return TestResult::failed('The storage settings are not valid. Check the bucket, region and folder.');
        }
        $path = 'system/connection-test-' . bin2hex(random_bytes(6)) . '.txt';
        $body = 'connection test ' . gmdate('c');
        try {
            $storage->put($path, $body, 'text/plain');
            $read = $storage->get($path);
            $storage->delete($path);
        } catch (Throwable $e) {
            return TestResult::failed(self::describe($e));
        }
        if ($read !== $body) {
            return TestResult::failed('The storage test failed: the file read back did not match.');
        }
        $where = $storage->prefix() === '' ? 'the bucket root' : 'the folder ' . $storage->prefix();

        return TestResult::ok("Wrote, read and deleted a test file in {$where}.");
    }

    /**
     * A safe, helpful message for an AWS failure.
     *
     * @param \Throwable $e Error.
     * @return string
     */
    public static function describe(Throwable $e): string
    {
        $code = $e instanceof AwsException ? (string)$e->getAwsErrorCode() : '';

        return match ($code) {
            'AccessDenied', 'AllAccessDisabled' => 'AWS refused access. Check that the keys may put, get and delete '
                . 'objects in this bucket and folder.',
            'NoSuchBucket' => 'The bucket does not exist. Check the bucket name.',
            'InvalidAccessKeyId' => 'AWS does not recognise this access key ID.',
            'SignatureDoesNotMatch' => 'The secret access key does not match the access key ID.',
            'PermanentRedirect', 'AuthorizationHeaderMalformed', 'IllegalLocationConstraintException'
                => 'The bucket is in a different region. Check the region.',
            'RequestTimeTooSkewed' => 'The server clock differs too much from AWS. Ask the platform administrator.',
            '' => 'Could not reach Amazon S3. Check the region, or try again later.',
            default => 'The storage test failed (AWS error ' . preg_replace('/[^A-Za-z]/', '', $code) . ').',
        };
    }

    /**
     * Test seam.
     *
     * @param array<string, mixed> $settings Settings.
     * @param array<string, string> $secrets Keys.
     * @return \App\Storage\TenantStorage
     */
    protected function storage(array $settings, #[SensitiveParameter] array $secrets): TenantStorage
    {
        return TenantStorage::fromSettings($settings, $secrets);
    }
}
