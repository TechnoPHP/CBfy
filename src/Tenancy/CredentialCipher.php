<?php
declare(strict_types=1);

namespace App\Tenancy;

use App\Tenancy\Exception\CredentialCipherException;
use SensitiveParameter;
use SodiumException;

/**
 * Encrypts tenant database passwords at rest (libsodium secretbox: XSalsa20-Poly1305).
 *
 * Stored format: "<keyId>:<base64(nonce . ciphertext)>", e.g. "v1:AbC...". The key id
 * allows key rotation: new values use the current key, old values decrypt with the
 * key named in their prefix. Plaintext exists only in memory and is never logged.
 * Error messages never contain plaintext, ciphertext or key material.
 */
final class CredentialCipher
{
    private const KEY_ID_PATTERN = '/^[a-z0-9]{1,16}$/';

    /**
     * @var array<string, string> key id => raw 32-byte key
     */
    private array $keys = [];

    /**
     * @param string $currentKeyId Key id used for new encryptions.
     * @param array<string, string> $base64Keys key id => base64-encoded 32-byte key.
     * @throws \App\Tenancy\Exception\CredentialCipherException When a key is missing or malformed.
     */
    public function __construct(
        private readonly string $currentKeyId,
        #[SensitiveParameter]
        array $base64Keys,
    ) {
        foreach ($base64Keys as $id => $encoded) {
            if (!preg_match(self::KEY_ID_PATTERN, (string)$id)) {
                throw new CredentialCipherException('Invalid credential key id.');
            }
            $raw = base64_decode($encoded, true);
            if ($raw === false || strlen($raw) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
                throw new CredentialCipherException(sprintf(
                    'Credential key "%s" must be base64 of exactly %d bytes.',
                    $id,
                    SODIUM_CRYPTO_SECRETBOX_KEYBYTES,
                ));
            }
            $this->keys[(string)$id] = $raw;
        }
        if (!isset($this->keys[$currentKeyId])) {
            throw new CredentialCipherException(
                'The current credential key is not configured (TENANT_CREDENTIALS_KEY).',
            );
        }
    }

    /**
     * Builds the cipher from the Tenancy configuration.
     *
     * @param array<string, mixed> $config `Tenancy` config.
     * @return self
     */
    public static function fromConfig(#[SensitiveParameter] array $config): self
    {
        $keyId = (string)($config['credentialsKeyId'] ?? 'v1');
        $key = $config['credentialsKey'] ?? null;
        if (!is_string($key) || $key === '') {
            throw new CredentialCipherException('TENANT_CREDENTIALS_KEY is not configured.');
        }

        return new self($keyId, [$keyId => $key]);
    }

    /**
     * Generates a new random key, base64-encoded (for setup scripts and tests).
     *
     * @return string
     */
    public static function generateKey(): string
    {
        return base64_encode(sodium_crypto_secretbox_keygen());
    }

    /**
     * @param string $plaintext Secret to encrypt.
     * @return string "<keyId>:<base64>"
     */
    public function encrypt(#[SensitiveParameter] string $plaintext): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $cipher = sodium_crypto_secretbox($plaintext, $nonce, $this->keys[$this->currentKeyId]);

        return $this->currentKeyId . ':' . base64_encode($nonce . $cipher);
    }

    /**
     * @param string $stored Value produced by encrypt().
     * @return string Plaintext.
     * @throws \App\Tenancy\Exception\CredentialCipherException When the value is malformed, the key is
     *   unknown or authentication fails (tampered or wrong key).
     */
    public function decrypt(#[SensitiveParameter] string $stored): string
    {
        $pos = strpos($stored, ':');
        if ($pos === false) {
            throw new CredentialCipherException('Encrypted credential is malformed.');
        }
        $keyId = substr($stored, 0, $pos);
        if (!isset($this->keys[$keyId])) {
            throw new CredentialCipherException('Encrypted credential uses an unknown key id.');
        }
        $raw = base64_decode(substr($stored, $pos + 1), true);
        $min = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES;
        if ($raw === false || strlen($raw) < $min) {
            throw new CredentialCipherException('Encrypted credential is malformed.');
        }

        try {
            $plain = sodium_crypto_secretbox_open(
                substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
                substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
                $this->keys[$keyId],
            );
        } catch (SodiumException) {
            $plain = false;
        }
        if ($plain === false) {
            throw new CredentialCipherException('Encrypted credential could not be decrypted.');
        }

        return $plain;
    }

    /**
     * Never expose keys through var_dump/debug().
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['currentKeyId' => $this->currentKeyId, 'keys' => '[REDACTED]'];
    }
}
