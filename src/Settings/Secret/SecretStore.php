<?php
declare(strict_types=1);

namespace App\Settings\Secret;

use SensitiveParameter;

/**
 * Where integration secrets live (Phase 04, decision P4-D1).
 *
 * seal() turns a store's secrets for one integration into an opaque string that is saved in
 * integration_configurations.secrets_enc; open() turns it back, for SERVER use only (never sent to
 * the browser). The default implementation encrypts into the store database
 * (EncryptedSecretStore); a GCP Secret Manager implementation can return a reference instead and
 * keep the value outside the database, without changing callers.
 */
interface SecretStore
{
    /**
     * @param string $tenantUuid Store uuid (bound into the sealed value).
     * @param string $integrationCode Integration code (bound into the sealed value).
     * @param array<string, string> $secrets name => value
     * @return string Opaque sealed value / reference.
     */
    public function seal(string $tenantUuid, string $integrationCode, #[SensitiveParameter] array $secrets): string;

    /**
     * @param string $tenantUuid Store uuid.
     * @param string $integrationCode Integration code.
     * @param string $sealed Value from seal().
     * @return array<string, string> name => value
     * @throws \App\Settings\Secret\SecretStoreException When it cannot be opened (wrong store, key, tampered).
     */
    public function open(string $tenantUuid, string $integrationCode, string $sealed): array;

    /**
     * @return bool False when no key / backend is configured on the server.
     */
    public function isAvailable(): bool;
}
