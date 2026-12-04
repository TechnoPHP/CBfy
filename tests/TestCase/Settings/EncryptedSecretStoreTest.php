<?php
declare(strict_types=1);

namespace App\Test\TestCase\Settings;

use App\Settings\Secret\EncryptedSecretStore;
use App\Settings\Secret\SecretStoreException;
use Cake\TestSuite\TestCase;

/**
 * Store secrets at rest (Phase 04, decision P4-D1).
 */
class EncryptedSecretStoreTest extends TestCase
{
    private function store(string $id = 'v1', ?string $key = null): EncryptedSecretStore
    {
        return new EncryptedSecretStore($id, [$id => $key ?? base64_encode(str_repeat('k', 32))]);
    }

    public function testSealAndOpen(): void
    {
        $store = $this->store();
        $sealed = $store->seal('store-a', 'smtp', ['password' => 'Pa55-word!']);
        $this->assertStringStartsWith('v1:', $sealed);
        $this->assertStringNotContainsString('Pa55', $sealed);
        $this->assertNotSame($sealed, $store->seal('store-a', 'smtp', ['password' => 'Pa55-word!']), 'random nonce');
        $this->assertSame(['password' => 'Pa55-word!'], $store->open('store-a', 'smtp', $sealed));
    }

    public function testBoundToTheStoreAndIntegration(): void
    {
        $store = $this->store();
        $sealed = $store->seal('store-a', 'smtp', ['password' => 'x']);
        foreach ([['store-b', 'smtp'], ['store-a', 'other']] as [$tenant, $code]) {
            try {
                $store->open($tenant, $code, $sealed);
                $this->fail("opened for {$tenant}/{$code}");
            } catch (SecretStoreException $e) {
                $this->assertStringNotContainsString('x', strtolower(str_replace(['tenant', 'key', 'tampered', 'wrong', 'store', 'cannot', 'be', 'read', 'value', 'or'], '', $e->getMessage())));
            }
        }
    }

    public function testWrongKeyOrTamperingFails(): void
    {
        $sealed = $this->store()->seal('store-a', 'smtp', ['password' => 'x']);
        $this->expectException(SecretStoreException::class);
        $this->store('v1', base64_encode(str_repeat('z', 32)))->open('store-a', 'smtp', $sealed);
    }

    public function testTamperedValueFails(): void
    {
        $store = $this->store();
        $sealed = $store->seal('store-a', 'smtp', ['password' => 'x']);
        $raw = base64_decode(substr($sealed, 3), true);
        $raw[strlen($raw) - 1] = chr(ord($raw[strlen($raw) - 1]) ^ 1);
        $this->expectException(SecretStoreException::class);
        $store->open('store-a', 'smtp', 'v1:' . base64_encode($raw));
    }

    public function testNotAvailableWithoutAKey(): void
    {
        $store = new EncryptedSecretStore(null, []);
        $this->assertFalse($store->isAvailable());
        $this->expectException(SecretStoreException::class);
        $store->seal('store-a', 'smtp', ['password' => 'x']);
    }

    public function testRejectsBadKeysAndHidesThemInDumps(): void
    {
        $this->assertStringNotContainsString('kkkk', print_r($this->store(), true));
        $this->expectException(SecretStoreException::class);
        new EncryptedSecretStore('v1', ['v1' => base64_encode('short')]);
    }
}
