<?php
declare(strict_types=1);

namespace App\Settings\Secret;

use Cake\Core\Configure;
use SensitiveParameter;
use SodiumException;

/**
 * Default SecretStore (decision P4-D1): secrets encrypted into the store's own database.
 *
 * - XChaCha20-Poly1305 (libsodium AEAD) with a key from TENANT_SETTINGS_KEY (server
 *   environment only), separate from the Phase 02 TENANT_CREDENTIALS_KEY.
 * - Associated data = "<store uuid>|<integration code>", so a value copied to another store's
 *   database or to another integration cannot be opened.
 * - Format "<keyId>:<base64(nonce . ciphertext)>"; the key id allows rotation (old ids can be
 *   kept for reading).
 */
final class EncryptedSecretStore implements SecretStore
{
    private const KEY_ID_PATTERN = '/^[a-z0-9]{1,16}$/';

    /**
     * @var array<string, string> key id => raw 32-byte key
     */
    private array $keys = [];

    /**
     * @param string|null $currentKeyId Key id used for new values.
     * @param array<string, string> $base64Keys key id => base64 key.
     */
    public function __construct(
        private readonly ?string $currentKeyId,
        #[SensitiveParameter]
        array $base64Keys,
    ) {
        foreach ($base64Keys as $id => $encoded) {
            $raw = base64_decode($encoded, true);
            if (
                !preg_match(self::KEY_ID_PATTERN, (string)$id)
                || $raw === false
                || strlen($raw) !== SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES
            ) {
                throw new SecretStoreException('TENANT_SETTINGS_KEY must be base64 of exactly 32 bytes.');
            }
            $this->keys[(string)$id] = $raw;
        }
    }

    /**
     * From `StoreSettings.secretsKeyId` / `StoreSettings.secretsKey` (empty key = not available).
     *
     * @return self
     */
    public static function fromConfig(): self
    {
        $key = Configure::read('StoreSettings.secretsKey');
        $keyId = (string)Configure::read('StoreSettings.secretsKeyId', 'v1');
        if (!is_string($key) || $key === '') {
            return new self(null, []);
        }

        return new self($keyId, [$keyId => $key]);
    }

    /**
     * @return bool
     */
    public function isAvailable(): bool
    {
        return $this->currentKeyId !== null && isset($this->keys[$this->currentKeyId]);
    }

    /**
     * @param string $tenantUuid Store uuid.
     * @param string $integrationCode Code.
     * @param array<string, string> $secrets Secrets.
     * @return string
     */
    public function seal(string $tenantUuid, string $integrationCode, #[SensitiveParameter] array $secrets): string
    {
        if (!$this->isAvailable() || $this->currentKeyId === null) {
            throw new SecretStoreException('Secret storage is not configured on the server (TENANT_SETTINGS_KEY).');
        }
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $plain = json_encode($secrets, JSON_THROW_ON_ERROR);
        try {
            $cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt(
                $plain,
                self::associatedData($tenantUuid, $integrationCode),
                $nonce,
                $this->keys[$this->currentKeyId],
            );
        } finally {
            sodium_memzero($plain);
        }

        return $this->currentKeyId . ':' . base64_encode($nonce . $cipher);
    }

    /**
     * @param string $tenantUuid Store uuid.
     * @param string $integrationCode Code.
     * @param string $sealed Sealed value.
     * @return array<string, string>
     */
    public function open(string $tenantUuid, string $integrationCode, string $sealed): array
    {
        $parts = explode(':', $sealed, 2);
        $key = count($parts) === 2 ? ($this->keys[$parts[0]] ?? null) : null;
        $raw = count($parts) === 2 ? base64_decode($parts[1], true) : false;
        $nonceLength = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
        if ($key === null || $raw === false || strlen($raw) <= $nonceLength) {
            throw new SecretStoreException('Stored secret cannot be read (unknown key or malformed value).');
        }
        try {
            $plain = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(
                substr($raw, $nonceLength),
                self::associatedData($tenantUuid, $integrationCode),
                substr($raw, 0, $nonceLength),
                $key,
            );
        } catch (SodiumException) {
            $plain = false;
        }
        if ($plain === false) {
            throw new SecretStoreException('Stored secret cannot be read (wrong store, key or tampered value).');
        }
        $decoded = json_decode($plain, true);
        sodium_memzero($plain);
        if (!is_array($decoded)) {
            throw new SecretStoreException('Stored secret cannot be read.');
        }

        $out = [];
        foreach ($decoded as $name => $value) {
            if (is_string($name) && is_string($value)) {
                $out[$name] = $value;
            }
        }

        return $out;
    }

    /**
     * @param string $tenantUuid Store uuid.
     * @param string $integrationCode Code.
     * @return string
     */
    private static function associatedData(string $tenantUuid, string $integrationCode): string
    {
        return $tenantUuid . '|' . $integrationCode;
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['currentKeyId' => $this->currentKeyId, 'keys' => '[REDACTED]'];
    }
}
