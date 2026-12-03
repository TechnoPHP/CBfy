<?php
declare(strict_types=1);

namespace App\Service\Auth;

use App\Auth\Actor;
use App\Auth\AuditLogger;
use App\Auth\EmailAddress;
use App\Auth\PasswordHasher;
use App\Auth\RateLimiter;
use App\Auth\Realm;
use App\Error\ApiException;
use App\Error\ErrorCode;
use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\I18n\DateTime;
use Cake\ORM\TableRegistry;
use SensitiveParameter;

/**
 * Password login for one realm (staff or customer), with the Phase 03 abuse protections:
 *
 * - per IP (per store, per realm): 20 failed attempts / 15 min, then 429 + Retry-After
 * - per account: 5 failures lock the account for 15 min; every further 5 failures double the
 *   lock, up to 24 h. While locked even the right password fails.
 * - one 401 INVALID_CREDENTIALS message for unknown email, wrong password, locked or disabled
 *   account; a full argon2id verification runs in every case (no timing difference).
 * - customers whose email is not verified get 403 EMAIL_NOT_VERIFIED, but only after the right
 *   password, so it reveals nothing to someone without the password.
 * Staff and customer counters are separate (decision P3-D6). Every outcome is audited.
 */
final class LoginService
{
    public const FAILED_MESSAGE = 'Invalid email or password, or the account is temporarily locked.';

    /**
     * @param \App\Auth\RateLimiter $limiter Limiter.
     * @param \App\Auth\AuditLogger $audit Audit.
     */
    public function __construct(
        private readonly RateLimiter $limiter,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * @param \App\Auth\Realm $realm Realm.
     * @param mixed $email Email input.
     * @param mixed $password Password input.
     * @param string|null $ip Client IP.
     * @return \Cake\Datasource\EntityInterface The signed-in account.
     * @throws \App\Error\ApiException 401 / 403 / 429.
     */
    public function login(
        Realm $realm,
        mixed $email,
        #[SensitiveParameter] mixed $password,
        ?string $ip,
    ): EntityInterface {
        $email = EmailAddress::normalize($email);
        $password = is_string($password) ? $password : '';
        $ipBucket = $realm->value . '.login_ip';
        $anonymous = Actor::anonymous($realm, $ip);

        $retry = $this->limiter->retryAfter($ipBucket, (string)$ip, 'login_ip');
        if ($retry > 0) {
            $this->audit->record($anonymous, "{$realm->value}.login.rate_limited");
            throw ApiException::rateLimited($retry);
        }

        $table = TableRegistry::getTableLocator()->get($realm->usersTable());
        $user = $email === '' || mb_strlen($password) > 1000
            ? null
            : $table->find()->where(['email' => $email])->first();
        $user = $user instanceof EntityInterface ? $user : null;
        $now = DateTime::now();
        $locked = $user !== null && $user->get('locked_until') !== null && $now->lessThan($user->get('locked_until'));

        $hash = $user !== null && !$locked ? $user->get('password_hash') : null;
        $valid = PasswordHasher::verifyOrDummy($password, is_string($hash) ? $hash : null);
        $status = $user?->get('status');
        $usable = $realm === Realm::Staff
            ? $status === 'active'
            : in_array($status, ['active', 'pending_verification'], true);

        if (!$valid || $user === null || $locked || !$usable) {
            $this->limiter->hit($ipBucket, (string)$ip, 'login_ip');
            $reason = match (true) {
                $user === null => 'unknown_account',
                $locked => 'locked',
                $valid => 'inactive',
                default => 'wrong_password',
            };
            if ($user !== null && !$locked && !$valid) {
                $this->countFailure($realm, $user, $anonymous);
            }
            $this->audit->record(
                $anonymous,
                "{$realm->value}.login.failed",
                $user !== null ? $this->targetType($realm) : null,
                $user?->get('id'),
                ['reason' => $reason],
            );
            throw new ApiException(ErrorCode::INVALID_CREDENTIALS, self::FAILED_MESSAGE, 401);
        }

        if ($realm === Realm::Customer && $status === 'pending_verification') {
            throw new ApiException(
                ErrorCode::EMAIL_NOT_VERIFIED,
                'Please confirm your email address first. We can send the email again.',
                403,
            );
        }

        $user->set('failed_logins', 0);
        $user->set('locked_until', null);
        $user->set('last_login_at', $now);
        if (is_string($hash) && PasswordHasher::needsRehash($hash)) {
            $user->set('password_hash', PasswordHasher::hash($password));
        }
        $table->saveOrFail($user);

        $this->audit->record(
            $realm === Realm::Staff
                ? Actor::staff((int)$user->get('id'), '', [], $ip)
                : Actor::customer((int)$user->get('id'), $ip),
            "{$realm->value}.login.succeeded",
            $this->targetType($realm),
            $user->get('id'),
        );

        return $user;
    }

    /**
     * @param \App\Auth\Realm $realm Realm.
     * @param \Cake\Datasource\EntityInterface $user Account.
     * @param \App\Auth\Actor $actor Anonymous actor.
     * @return void
     */
    private function countFailure(Realm $realm, EntityInterface $user, Actor $actor): void
    {
        $max = max(1, (int)Configure::read('Auth.lockout.maxFailures', 5));
        $base = (int)Configure::read('Auth.lockout.baseSeconds', 900);
        $cap = (int)Configure::read('Auth.lockout.maxSeconds', 86400);
        $failures = (int)$user->get('failed_logins') + 1;
        $user->set('failed_logins', $failures);
        if ($failures % $max === 0) {
            $exponent = min(20, intdiv($failures, $max) - 1);
            $seconds = (int)min($cap, $base * (2 ** $exponent));
            $user->set('locked_until', DateTime::now()->addSeconds($seconds));
            $this->audit->record($actor, "{$realm->value}.login.locked", $this->targetType($realm), $user->get('id'), [
                'failures' => $failures,
                'locked_seconds' => $seconds,
            ]);
        }
        TableRegistry::getTableLocator()->get($realm->usersTable())->saveOrFail($user);
    }

    /**
     * @param \App\Auth\Realm $realm Realm.
     * @return string
     */
    private function targetType(Realm $realm): string
    {
        return $realm === Realm::Staff ? 'staff_user' : 'customer';
    }
}
