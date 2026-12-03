<?php
declare(strict_types=1);

namespace App\Auth;

use App\Mailer\AuthMailer;
use App\Tenancy\TenantContextHolder;
use Cake\Core\Configure;
use Cake\Log\Log;
use SensitiveParameter;
use Throwable;

/**
 * Sends authentication emails for the active store, with links built from the store's PRIMARY
 * host and Auth.urlScheme, and the token in the URL fragment.
 *
 * Sending is synchronous for now (a queue comes with Phase 23). A failure is logged without
 * the link and never fails the request: endpoints that answer 202 still answer 202.
 */
final class AuthNotifier
{
    /** SPA / storefront paths that read #token=... */
    public const STAFF_ACCEPT_INVITATION = '/admin/accept-invitation';
    public const STAFF_RESET_PASSWORD = '/admin/reset-password';
    public const CUSTOMER_RESET_PASSWORD = '/account/reset-password';
    public const CUSTOMER_VERIFY_EMAIL = '/account/verify-email';

    /**
     * @param string $email To.
     * @param string $name Name.
     * @param string $token Raw token.
     * @param bool $owner Store owner's first invitation.
     * @return bool Sent.
     */
    public function staffInvitation(string $email, string $name, #[SensitiveParameter] string $token, bool $owner): bool
    {
        return $this->send('staffInvitation', [
            $email,
            $name,
            $this->storeName(),
            $this->link(self::STAFF_ACCEPT_INVITATION, $token),
            intdiv(TokenPurpose::ttl(TokenPurpose::INVITATION), 3600),
            $owner,
        ]);
    }

    /**
     * @param \App\Auth\Realm $realm Realm.
     * @param string $email To.
     * @param string $name Name.
     * @param string $token Raw token.
     * @return bool Sent.
     */
    public function passwordReset(Realm $realm, string $email, string $name, #[SensitiveParameter] string $token): bool
    {
        $path = $realm === Realm::Staff ? self::STAFF_RESET_PASSWORD : self::CUSTOMER_RESET_PASSWORD;

        return $this->send('passwordReset', [
            $email,
            $name,
            $this->storeName(),
            $this->link($path, $token),
            intdiv(TokenPurpose::ttl(TokenPurpose::PASSWORD_RESET), 60),
        ]);
    }

    /**
     * @param string $email To.
     * @param string $name Name.
     * @param string $token Raw token.
     * @return bool Sent.
     */
    public function emailVerification(string $email, string $name, #[SensitiveParameter] string $token): bool
    {
        return $this->send('emailVerification', [
            $email,
            $name,
            $this->storeName(),
            $this->link(self::CUSTOMER_VERIFY_EMAIL, $token),
            intdiv(TokenPurpose::ttl(TokenPurpose::EMAIL_VERIFICATION), 3600),
        ]);
    }

    /**
     * @param string $email To.
     * @param string $name Name.
     * @return bool Sent.
     */
    public function passwordChanged(string $email, string $name): bool
    {
        return $this->send('passwordChanged', [$email, $name, $this->storeName()]);
    }

    /**
     * Link to a store page with the token in the fragment.
     *
     * @param string $path Path.
     * @param string $token Raw token.
     * @return string
     */
    public function link(string $path, #[SensitiveParameter] string $token): string
    {
        $tenant = TenantContextHolder::require();
        $host = $tenant->primaryHost ?? $tenant->host ?? '';
        $scheme = Configure::read('Auth.urlScheme') === 'http' ? 'http' : 'https';

        return $scheme . '://' . $host . $path . '#token=' . rawurlencode($token);
    }

    /**
     * @return string
     */
    private function storeName(): string
    {
        $tenant = TenantContextHolder::require();

        return $tenant->displayName ?? ($tenant->primaryHost ?? 'your store');
    }

    /**
     * @param string $action Mailer action.
     * @param list<mixed> $args Arguments.
     * @return bool
     */
    private function send(string $action, array $args): bool
    {
        try {
            (new AuthMailer())->send($action, $args);

            return true;
        } catch (Throwable $e) {
            Log::error('Authentication email could not be sent', [
                'mail' => $action,
                'tenant_uuid' => TenantContextHolder::current()?->uuid,
                'cause' => $e::class,
            ]);

            return false;
        }
    }
}
