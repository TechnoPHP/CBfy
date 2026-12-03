<?php
declare(strict_types=1);

namespace App\Test\TestCase\Tenancy;

use App\Tenancy\CredentialCipher;
use App\Tenancy\Exception\CredentialCipherException;
use Cake\TestSuite\TestCase;

class CredentialCipherTest extends TestCase
{
    private const SECRET = 'correct-horse-battery-staple-9f3a';

    private function cipher(string $id = 'v1', ?string $key = null): CredentialCipher
    {
        return new CredentialCipher($id, [$id => $key ?? CredentialCipher::generateKey()]);
    }

    public function testRoundTripAndStoredValueIsNotPlaintext(): void
    {
        $cipher = $this->cipher();
        $stored = $cipher->encrypt(self::SECRET);

        $this->assertStringStartsWith('v1:', $stored);
        $this->assertStringNotContainsString(self::SECRET, $stored);
        $this->assertStringNotContainsString(base64_encode(self::SECRET), $stored);
        $this->assertSame(self::SECRET, $cipher->decrypt($stored));
    }

    public function testEachEncryptionUsesAFreshNonce(): void
    {
        $cipher = $this->cipher();
        $this->assertNotSame($cipher->encrypt(self::SECRET), $cipher->encrypt(self::SECRET));
    }

    public function testTamperedCiphertextFailsSafely(): void
    {
        $cipher = $this->cipher();
        $stored = $cipher->encrypt(self::SECRET);
        $raw = base64_decode(substr($stored, 3), true);
        $this->assertIsString($raw);
        $raw[strlen($raw) - 1] = chr(ord($raw[strlen($raw) - 1]) ^ 1);

        try {
            $cipher->decrypt('v1:' . base64_encode($raw));
            $this->fail('Tampered value must not decrypt');
        } catch (CredentialCipherException $e) {
            $this->assertStringNotContainsString(self::SECRET, $e->getMessage());
            $this->assertStringNotContainsString(base64_encode($raw), $e->getMessage());
        }
    }

    public function testWrongKeyFails(): void
    {
        $stored = $this->cipher()->encrypt(self::SECRET);
        $this->expectException(CredentialCipherException::class);
        $this->cipher()->decrypt($stored);
    }

    public function testUnknownKeyIdAndMalformedValuesFail(): void
    {
        $cipher = $this->cipher();
        foreach (['v9:' . base64_encode(str_repeat('x', 64)), 'no-separator', 'v1:!!notbase64!!', 'v1:' . base64_encode('short')] as $bad) {
            try {
                $cipher->decrypt($bad);
                $this->fail('Expected failure for malformed value');
            } catch (CredentialCipherException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testOldKeyStillDecryptsAfterRotation(): void
    {
        $k1 = CredentialCipher::generateKey();
        $stored = (new CredentialCipher('v1', ['v1' => $k1]))->encrypt(self::SECRET);
        $rotated = new CredentialCipher('v2', ['v1' => $k1, 'v2' => CredentialCipher::generateKey()]);

        $this->assertSame(self::SECRET, $rotated->decrypt($stored));
        $this->assertStringStartsWith('v2:', $rotated->encrypt(self::SECRET));
    }

    public function testRejectsBadKeyConfiguration(): void
    {
        $this->expectException(CredentialCipherException::class);
        new CredentialCipher('v1', ['v1' => base64_encode('too-short')]);
    }

    public function testMissingCurrentKeyIsRejected(): void
    {
        $this->expectException(CredentialCipherException::class);
        CredentialCipher::fromConfig(['credentialsKeyId' => 'v1', 'credentialsKey' => '']);
    }

    public function testDebugOutputHidesKeys(): void
    {
        $key = CredentialCipher::generateKey();
        $dump = print_r((new CredentialCipher('v1', ['v1' => $key]))->__debugInfo(), true);
        $this->assertStringNotContainsString($key, $dump);
        $this->assertStringContainsString('[REDACTED]', $dump);
    }
}
