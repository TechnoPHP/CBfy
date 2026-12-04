<?php
declare(strict_types=1);

namespace App\Mailer;

use App\Error\ApiException;
use App\Settings\Integration\IntegrationService;
use Cake\Log\Log;
use Cake\Mailer\Mailer;
use Cake\Mailer\Transport\SmtpTransport;
use Throwable;

/**
 * Which way a store's email goes (Phase 04, decision P4-D5): the store's own SMTP when its
 * integration is enabled and its last test passed, otherwise the platform default transport.
 * Shared by authentication emails (AuthNotifier) and form notifications (Phase 06).
 */
final class StoreTransport
{
    /**
     * Point the mailer at the store's SMTP when it is active.
     *
     * @param \Cake\Mailer\Mailer $mailer Mailer.
     * @param \App\Settings\Integration\IntegrationService $integrations Integrations.
     * @return bool True when the store's SMTP is used.
     */
    public static function configure(Mailer $mailer, IntegrationService $integrations): bool
    {
        try {
            $smtp = $integrations->activeSmtp();
        } catch (ApiException $e) {
            throw $e;
        } catch (Throwable $e) {
            // Store SMTP cannot be active (e.g. store not migrated yet): platform default.
            Log::warning('Store SMTP lookup failed; using the platform mail transport', ['cause' => $e::class]);
            $smtp = null;
        }
        if ($smtp === null) {
            return false;
        }
        $config = $smtp['transport'];
        unset($config['className']);
        $mailer->setTransport(new SmtpTransport($config));
        $mailer->setFrom($smtp['from_email'], $smtp['from_name']);
        if ($smtp['reply_to'] !== null) {
            $mailer->setReplyTo($smtp['reply_to']);
        }

        return true;
    }
}
