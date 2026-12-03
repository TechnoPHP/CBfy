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
use App\Auth\TokenPurpose;
use App\Auth\TokenService;
use App\Error\ApiException;
use Cake\Datasource\EntityInterface;
use Cake\I18n\DateTime;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Utility\Text;
use SensitiveParameter;

/**
 * Customer self-registration and email verification (APIs only in Phase 03, decision P3-D4).
 *
 * register() answers the same way whether or not the email is already registered (the endpoint
 * returns 202), so it cannot be used to discover customer emails. A new account is
 * `pending_verification` until the emailed link is used; then it is `active`.
 */
final class CustomerAccountService
{
    /**
     * @param \App\Auth\TokenService $tokens Tokens.
     * @param \App\Auth\RateLimiter $limiter Limiter.
     * @param \App\Auth\AuditLogger $audit Audit.
     * @param \App\Auth\AuthNotifier $notifier Mail.
     */
    public function __construct(
        private readonly TokenService $tokens,
        private readonly RateLimiter $limiter,
        private readonly AuditLogger $audit,
        private readonly AuthNotifier $notifier,
    ) {
    }

    /**
     * @param array<string, mixed> $data `email`, `password`, `first_name`, `last_name`.
     * @param string|null $ip Client IP.
     * @return void
     */
    public function register(#[SensitiveParameter] array $data, ?string $ip): void
    {
        $this->limiter->assertAllowed('customer.register_ip', (string)$ip, 'register_ip');
        $email = EmailAddress::normalize($data['email'] ?? null);
        $first = is_string($data['first_name'] ?? null) ? trim($data['first_name']) : '';
        $last = is_string($data['last_name'] ?? null) ? trim($data['last_name']) : '';
        $password = $data['password'] ?? null;

        $errors = [];
        if (!EmailAddress::isValid($email)) {
            $errors['email'] = ['Enter a valid email address.'];
        }
        if ($first === '' || mb_strlen($first) > 100) {
            $errors['first_name'] = ['Enter your first name (up to 100 characters).'];
        }
        if (mb_strlen($last) > 100) {
            $errors['last_name'] = ['Use up to 100 characters.'];
        }
        if (!is_string($password) || $password === '') {
            $errors['password'] = ['Enter a password.'];
        } elseif ($email !== '') {
            $passwordErrors = PasswordPolicy::errors($password, $email);
            if ($passwordErrors !== []) {
                $errors['password'] = $passwordErrors;
            }
        }
        if ($errors !== []) {
            throw ApiException::validation($errors);
        }
        assert(is_string($password));

        $this->limiter->assertAllowed('customer.register_email', $email, 'register_email');
        $this->limiter->hit('customer.register_ip', (string)$ip, 'register_ip');
        $this->limiter->hit('customer.register_email', $email, 'register_email');

        $table = self::customers();
        if ($table->exists(['email' => $email])) {
            // Same answer as a new registration; nothing is sent (no enumeration, no mail bombing).
            $this->audit->record(Actor::anonymous(Realm::Customer, $ip), 'customer.register.duplicate');

            return;
        }
        $customer = $table->saveOrFail($table->newEntity([
            'uuid' => Text::uuid(),
            'email' => $email,
            'first_name' => $first,
            'last_name' => $last,
            'password_hash' => PasswordHasher::hash($password),
            'status' => 'pending_verification',
            'password_changed_at' => DateTime::now(),
            'failed_logins' => 0,
        ], ['accessibleFields' => ['*' => true]]));
        $this->sendVerification($customer);
        $id = (int)$customer->get('id');
        $this->audit->record(Actor::customer($id, $ip), 'customer.registered', 'customer', $id);
    }

    /**
     * @param mixed $token Raw verification token.
     * @param string|null $ip Client IP.
     * @return void
     */
    public function verifyEmail(#[SensitiveParameter] mixed $token, ?string $ip): void
    {
        $this->limiter->assertAllowed('customer.token_ip', (string)$ip, 'token_ip');
        $this->limiter->hit('customer.token_ip', (string)$ip, 'token_ip');
        $customer = $this->tokens->consume(
            Realm::Customer,
            is_string($token) ? $token : '',
            TokenPurpose::EMAIL_VERIFICATION,
            function (int $id): EntityInterface {
                $customer = self::customers()->get($id);
                if ($customer->get('status') !== 'pending_verification') {
                    throw TokenService::invalidToken();
                }
                $customer->set('status', 'active');
                $customer->set('email_verified_at', DateTime::now());

                return self::customers()->saveOrFail($customer);
            },
        );
        $id = (int)$customer->get('id');
        $this->audit->record(Actor::customer($id, $ip), 'customer.email_verified', 'customer', $id);
    }

    /**
     * @param mixed $email Email.
     * @param string|null $ip Client IP.
     * @return void
     */
    public function resendVerification(mixed $email, ?string $ip): void
    {
        $this->limiter->assertAllowed('customer.register_ip', (string)$ip, 'register_ip');
        $this->limiter->hit('customer.register_ip', (string)$ip, 'register_ip');
        $email = EmailAddress::normalize($email);
        if (
            !EmailAddress::isValid($email)
            || $this->limiter->retryAfter('customer.register_email', $email, 'register_email') > 0
        ) {
            return;
        }
        $this->limiter->hit('customer.register_email', $email, 'register_email');
        $customer = self::customers()->find()->where(['email' => $email, 'status' => 'pending_verification'])->first();
        if ($customer instanceof EntityInterface) {
            $this->sendVerification($customer);
        }
    }

    /**
     * @param \Cake\Datasource\EntityInterface $customer Customer.
     * @return void
     */
    private function sendVerification(EntityInterface $customer): void
    {
        $token = $this->tokens->issue(Realm::Customer, (int)$customer->get('id'), TokenPurpose::EMAIL_VERIFICATION);
        $this->notifier->emailVerification(
            (string)$customer->get('email'),
            trim($customer->get('first_name') . ' ' . $customer->get('last_name')),
            $token,
        );
    }

    /**
     * @return \Cake\ORM\Table
     */
    private static function customers(): Table
    {
        $table = TableRegistry::getTableLocator()->get('Customers');

        return $table;
    }
}
