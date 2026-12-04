<?php
declare(strict_types=1);

namespace App\Auth;

use App\Error\ApiException;
use App\Mailer\AuthMailer;
use App\Settings\Integration\IntegrationCatalog;
use App\Settings\Integration\IntegrationService;
use App\Tenancy\TenantContextHolder;
use Cake\Core\Configure;
use Cake\Log\Log;
use Cake\Mailer\Transport\SmtpTransport;
use SensitiveParameter;
use Throwable;

/**
 * Sends authentication emails for the active store, with links built from the store's PRIMARY
 * host and Auth.urlScheme, and the token in the URL fragment.
 *
 * Sending is synchronous for now (a queue comes with Phase 23). A failure is logged without
 * the link and never fails the request: endpoints that answer 202 still answer 202.
 *
 * Phase 04 (P4-D5): when the store's SMTP integration is enabled and its last test passed, every
 * email goes through it, from the store's address; otherwise the platform default transport.
 */
final class AuthNotifier
{
    /**
     * @param \App\Settings\Integration\IntegrationService|null $integrations Store integrations
     *   (store SMTP, Phase 04); null = built from configuration when first needed.
     */
    public function __construct(private readonly ?IntegrationService $integrations = null)
    {
    }

    /** SPA / storefront paths that read #token=... */
    public const STAFF_ACCEPT_INVITATION = '/admin/accept-invitation';
    public const STAFF_RESET_PAGE = '/admin/reset-password';
    public const CUSTOMER_RESET_PAGE = '/account/reset-password';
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
        $path = $realm === Realm::Staff ? self::STAFF_RESET_PAGE : self::CUSTOMER_RESET_PAGE;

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
        $mailer = new AuthMailer();
        $viaStore = false;
        $integrations = $this->integrations ?? IntegrationService::default();
        try {
            // Phase 04 (decision P4-D5): the store's SMTP when enabled and its last test passed.
            try {
                $smtp = $integrations->activeSmtp();
            } catch (ApiException $e) {
                throw $e;
            } catch (Throwable $e) {
                // Store SMTP cannot be active (e.g. store not migrated yet): platform default.
                Log::warning('Store SMTP lookup failed; using the platform mail transport', ['cause' => $e::class]);
                $smtp = null;
            }
            if ($smtp !== null) {
                $config = $smtp['transport'];
                unset($config['className']);
                $mailer->setTransport(new SmtpTransport($config));
                $mailer->setFrom($smtp['from_email'], $smtp['from_name']);
                if ($smtp['reply_to'] !== null) {
                    $mailer->setReplyTo($smtp['reply_to']);
                }
                $viaStore = true;
            }
            $mailer->send($action, $args);

            return true;
        } catch (Throwable $e) {
            Log::error('Authentication email could not be sent', [
                'mail' => $action,
                'tenant_uuid' => TenantContextHolder::current()?->uuid,
                'via_store_smtp' => $viaStore,
                'cause' => $e::class,
            ]);
            if ($viaStore || $e instanceof ApiException) {
                // No silent fallback to the platform address: show the failure on the integration.
                try {
                    $integrations->markSendFailure(IntegrationCatalog::SMTP);
                } catch (Throwable) {
                    // Nothing more to do; already logged.
                }
            }

            return false;
        }
    }
}
