<?php
declare(strict_types=1);

namespace App\Test\TestCase\Auth;

use App\Auth\PasswordHasher;
use App\Auth\PasswordPolicy;
use Cake\TestSuite\TestCase;

/**
 * argon2id hashing and the approved password policy (12-200, not the email name).
 */
class PasswordTest extends TestCase
{
    public function testHashesWithArgon2id(): void
    {
        $hash = PasswordHasher::hash('Correct-Horse-1');
        $this->assertStringStartsWith('$argon2id$', $hash);
        $this->assertTrue(PasswordHasher::verifyOrDummy('Correct-Horse-1', $hash));
        $this->assertFalse(PasswordHasher::verifyOrDummy('wrong', $hash));
        $this->assertFalse(PasswordHasher::needsRehash($hash));
    }

    public function testUnknownAccountStillRunsAVerificationAndFails(): void
    {
        $this->assertFalse(PasswordHasher::verifyOrDummy('anything', null));
        $this->assertFalse(PasswordHasher::verifyOrDummy('anything', ''));
    }

    public function testOldHashesAreRehashed(): void
    {
        $this->assertTrue(PasswordHasher::needsRehash(password_hash('x', PASSWORD_BCRYPT)));
    }

    public function testPolicy(): void
    {
        $this->assertSame([], PasswordPolicy::errors('twelve chars', 'a@b.test'));
        $this->assertSame(['Use at least 12 characters.'], PasswordPolicy::errors('elevenchars', 'a@b.test'));
        $this->assertSame(['Use at most 200 characters.'], PasswordPolicy::errors(str_repeat('a', 201), 'x@y.test'));
        $this->assertSame(
            ['The password must not contain your email name.'],
            PasswordPolicy::errors('my-JaneDoe-password', 'janedoe@shop.test'),
        );
        // Very short email names are not checked (too many false positives).
        $this->assertSame([], PasswordPolicy::errors('a long password', 'al@shop.test'));
    }
}
