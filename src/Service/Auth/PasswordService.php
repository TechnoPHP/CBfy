<?php
declare(strict_types=1);

namespace App\Service\Auth;

use App\Auth\Actor;
use App\Auth\AuditLogger;
use App\Auth\AuthNotifier;
use App\Auth\EmailAddress;
use App\Auth\PasswordHasher;
use App\Auth\PasswordPolicy;
use App\Auth\RateLimiter;
use App\Auth\Realm;
use App\Auth\Session\SessionStore;
use App\Auth\TokenPurpose;
use App\Auth\TokenService;
use App\Error\ApiException;
use Cake\Datasource\EntityInterface;
use Cake\I18n\DateTime;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use SensitiveParameter;

/**
 * Forgot / reset / change password for one realm.
 *
 * - forgot(): always the same outcome for known and unknown emails (endpoint answers 202).
 *   Limits: per IP 10/h (429), per email 3/h (silently no further email).
 * - reset(): single-use token of the SAME realm and purpose; a weak password leaves the token
 *   usable. Clears lockout, signs the account out everywhere, emails "password changed".
 * - change(): needs the current password; signs out every OTHER session of the account.
 */
final class PasswordService
{
    /**
     * @param \App\Auth\TokenService $tokens Tokens.
     * @param \App\Auth\Session\SessionStore $sessions Sessions.
     * @param \App\Auth\RateLimiter $limiter Limiter.
     * @param \App\Auth\AuditLogger $audit Audit.
     * @param \App\Auth\AuthNotifier $notifier Mail.
     */
    public function __construct(
        private readonly TokenService $tokens,
        private readonly SessionStore $sessions,
        private readonly RateLimiter $limiter,
        private readonly AuditLogger $audit,
        private readonly AuthNotifier $notifier,
    ) {
    }

    /**
     * @param \App\Auth\Realm $realm Realm.
     * @param mixed $email Email input.
     * @param string|null $ip Client IP.
     * @return void
     */
    public function forgot(Realm $realm, mixed $email, ?string $ip): void
    {
        $email = EmailAddress::normalize($email);
        $this->limiter->assertAllowed($realm->value . '.forgot_ip', (string)$ip, 'forgot_ip');
        $this->limiter->hit($realm->value . '.forgot_ip', (string)$ip, 'forgot_ip');
        if (!EmailAddress::isValid($email)) {
            return;
        }
        if ($this->limiter->retryAfter($realm->value . '.forgot_email', $email, 'forgot_email') > 0) {
            return;
        }
        $this->limiter->hit($realm->value . '.forgot_email', $email, 'forgot_email');

        $user = self::users($realm)->find()->where(['email' => $email, 'status' => 'active'])->first();
        if (!$user instanceof EntityInterface) {
            return;
        }
        $token = $this->tokens->issue($realm, (int)$user->get('id'), TokenPurpose::PASSWORD_RESET);
        $this->notifier->passwordReset($realm, $email, self::displayName($realm, $user), $token);
        $this->audit->record(
            Actor::anonymous($realm, $ip),
            "{$realm->value}.password_reset.requested",
            self::targetType($realm),
            $user->get('id'),
        );
    }

    /**
     * @param \App\Auth\Realm $realm Realm.
     * @param mixed $token Raw token.
     * @param mixed $password New password.
     * @param string|null $ip Client IP.
     * @return void
     */
    public function reset(
        Realm $realm,
        #[SensitiveParameter] mixed $token,
        #[SensitiveParameter] mixed $password,
        ?string $ip,
    ): void {
        $this->limiter->assertAllowed($realm->value . '.token_ip', (string)$ip, 'token_ip');
        $this->limiter->hit($realm->value . '.token_ip', (string)$ip, 'token_ip');
        $password = self::requirePassword($password, 'password');

        $user = $this->tokens->consume(
            $realm,
            is_string($token) ? $token : '',
            TokenPurpose::PASSWORD_RESET,
            function (int $userId) use ($realm, $password): EntityInterface {
                $user = self::users($realm)->get($userId);
                if ($user->get('status') !== 'active') {
                    throw TokenService::invalidToken();
                }
                PasswordPolicy::assert($password, (string)$user->get('email'));
                self::applyPassword($realm, $user, $password);

                return $user;
            },
        );
        $id = (int)$user->get('id');
        $this->sessions->destroyAllFor($realm, $id);
        $this->audit->record(
            Actor::anonymous($realm, $ip),
            "{$realm->value}.password_reset.completed",
            self::targetType($realm),
            $id,
        );
        $this->notifier->passwordChanged((string)$user->get('email'), self::displayName($realm, $user));
    }

    /**
     * @param \App\Auth\Realm $realm Realm.
     * @param int $userId Signed-in account.
     * @param mixed $current Current password.
     * @param mixed $password New password.
     * @param string|null $keepSessionId Hashed id of the caller's session (kept).
     * @param \App\Auth\Actor $actor Actor.
     * @return void
     */
    public function change(
        Realm $realm,
        int $userId,
        #[SensitiveParameter] mixed $current,
        #[SensitiveParameter] mixed $password,
        ?string $keepSessionId,
        Actor $actor,
    ): void {
        $user = self::users($realm)->get($userId);
        $hash = $user->get('password_hash');
        if (!PasswordHasher::verifyOrDummy(is_string($current) ? $current : '', is_string($hash) ? $hash : null)) {
            throw ApiException::validation(['current_password' => ['The current password is not correct.']]);
        }
        $password = self::requirePassword($password, 'password');
        PasswordPolicy::assert($password, (string)$user->get('email'));
        self::applyPassword($realm, $user, $password);
        $this->tokens->invalidate($realm, $userId, TokenPurpose::PASSWORD_RESET);
        $this->sessions->destroyAllFor($realm, $userId, $keepSessionId);
        $this->audit->record($actor, "{$realm->value}.password.changed", self::targetType($realm), $userId);
        $this->notifier->passwordChanged((string)$user->get('email'), self::displayName($realm, $user));
    }

    /**
     * @param \App\Auth\Realm $realm Realm.
     * @param \Cake\Datasource\EntityInterface $user Account.
     * @param string $password Accepted password.
     * @return void
     */
    public static function applyPassword(
        Realm $realm,
        EntityInterface $user,
        #[SensitiveParameter] string $password,
    ): void {
        $user->set('password_hash', PasswordHasher::hash($password));
        $user->set('password_changed_at', DateTime::now());
        $user->set('failed_logins', 0);
        $user->set('locked_until', null);
        self::users($realm)->saveOrFail($user);
    }

    /**
     * @param mixed $password Input.
     * @param string $field Field name.
     * @return string
     */
    public static function requirePassword(#[SensitiveParameter] mixed $password, string $field): string
    {
        if (!is_string($password) || $password === '') {
            throw ApiException::validation([$field => ['Enter a password.']]);
        }

        return $password;
    }

    /**
     * @param \App\Auth\Realm $realm Realm.
     * @param \Cake\Datasource\EntityInterface $user Account.
     * @return string
     */
    public static function displayName(Realm $realm, EntityInterface $user): string
    {
        return $realm === Realm::Staff
            ? (string)$user->get('name')
            : trim($user->get('first_name') . ' ' . $user->get('last_name'));
    }

    /**
     * @param \App\Auth\Realm $realm Realm.
     * @return string
     */
    public static function targetType(Realm $realm): string
    {
        return $realm === Realm::Staff ? 'staff_user' : 'customer';
    }

    /**
     * @param \App\Auth\Realm $realm Realm.
     * @return \Cake\ORM\Table
     */
    private static function users(Realm $realm): Table
    {
        $table = TableRegistry::getTableLocator()->get($realm->usersTable());

        return $table;
    }
}
