<?php
declare(strict_types=1);

namespace App\Settings\Integration;

use SensitiveParameter;

/**
 * Runs a safe connection test for one integration, on the server.
 */
interface IntegrationTester
{
    /**
     * @param string $tenantUuid Store uuid.
     * @param array<string, mixed> $settings Non-secret settings.
     * @param array<string, string> $secrets Decrypted secrets (server-side only).
     * @param string|null $recipient Optional test recipient (email tests).
     * @return \App\Settings\Integration\TestResult
     */
    public function test(
        string $tenantUuid,
        array $settings,
        #[SensitiveParameter] array $secrets,
        ?string $recipient,
    ): TestResult;
}
