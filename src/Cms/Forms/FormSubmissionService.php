<?php
declare(strict_types=1);

namespace App\Cms\Forms;

use App\Auth\RateLimiter;
use App\Cms\PageService;
use App\Error\ApiException;
use App\Mailer\FormMailer;
use App\Mailer\StoreTransport;
use App\Settings\Integration\IntegrationCatalog;
use App\Settings\Integration\IntegrationService;
use App\Settings\SettingsService;
use App\Tenancy\TenantContextHolder;
use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\Http\ServerRequest;
use Cake\I18n\DateTime;
use Cake\Log\Log;
use Cake\ORM\TableRegistry;
use Cake\Utility\Text;
use Throwable;

/**
 * Storefront contact and newsletter forms (Phase 06, P6-D2, P6-D13).
 *
 * A submission names the page and the widget it came from; only a widget on a LIVE page counts,
 * and its published settings (recipient, consent text) are used, never values from the request.
 * Guarded by FormGuard (CSRF cookie + token, time, honeypot) and rate limits per visitor IP and
 * per store. Visitor IPs are stored only as a keyed hash.
 */
final class FormSubmissionService
{
    public const CONTACT = 'contact_form';

    public const NEWSLETTER = 'newsletter';

    /**
     * @param \App\Cms\PageService $pages Pages.
     * @param \App\Auth\RateLimiter $limiter Rate limiter.
     * @param \App\Settings\SettingsService $settings Settings (store contact email, name).
     * @param \App\Settings\Integration\IntegrationService $integrations Integrations (store SMTP).
     */
    public function __construct(
        private readonly PageService $pages,
        private readonly RateLimiter $limiter,
        private readonly SettingsService $settings,
        private readonly IntegrationService $integrations,
    ) {
    }

    /**
     * @param string $type contact_form|newsletter
     * @param \Cake\Http\ServerRequest $request Request.
     * @param int|null $now Time (tests).
     * @return array{status: string, path?: string, widget?: string, page?: array<string, mixed>, errors?: array<string, string>, values?: array<string, string>, message?: string}
     *   status: sent (or a silently ignored bot), invalid (errors/message, page re-rendered), missing (no such live form)
     */
    public function submit(string $type, ServerRequest $request, ?int $now = null): array
    {
        $widgetId = $request->getData('widget');
        $form = $this->pages->liveFormWidget($request->getData('page'), $widgetId, $type);
        if ($form === null) {
            return ['status' => 'missing'];
        }
        $base = ['path' => $form['path'], 'widget' => (string)$widgetId, 'page' => $form['page']];
        $guard = FormGuard::check($request, $now);
        if ($guard === FormGuard::BOT) {
            return ['status' => 'sent'] + $base;
        }
        if ($guard === FormGuard::INVALID) {
            $expired = 'The form had expired. Please check your details and send it again.';

            return ['status' => 'invalid', 'message' => $expired]
                + $base + ['values' => self::values($request, $type)];
        }
        $ip = (string)$request->clientIp();
        $bucket = 'form.' . $type;
        try {
            $this->limiter->assertAllowed($bucket . '_ip', $ip, 'form_ip');
            $this->limiter->assertAllowed('form.store', 'store', 'form_store');
        } catch (ApiException) {
            $tooMany = 'Too many messages were sent from here. Please try again later.';

            return ['status' => 'invalid', 'message' => $tooMany]
                + $base + ['values' => self::values($request, $type)];
        }
        $values = self::values($request, $type);
        $errors = $type === self::CONTACT
            ? self::contactErrors($values, (bool)($form['settings']['ask_phone'] ?? false))
            : self::newsletterErrors($values, $request->getData('consent'));
        if ($errors !== []) {
            return ['status' => 'invalid', 'errors' => $errors, 'values' => $values] + $base;
        }
        $this->limiter->hit($bucket . '_ip', $ip, 'form_ip');
        $this->limiter->hit('form.store', 'store', 'form_store');
        $ipHash = self::ipHash($ip);
        if ($type === self::CONTACT) {
            $this->saveContact($values, $form, $ipHash, (bool)($form['settings']['ask_phone'] ?? false));
        } else {
            $this->saveSubscriber($values, $form, $ipHash);
        }

        return ['status' => 'sent'] + $base;
    }

    /**
     * @param array<string, string> $values Values.
     * @param array{page: array<string, mixed>, path: string, settings: array<string, mixed>} $form Form.
     * @param string $ipHash IP hash.
     * @param bool $askPhone Phone asked.
     * @return void
     */
    private function saveContact(array $values, array $form, string $ipHash, bool $askPhone): void
    {
        $table = TableRegistry::getTableLocator()->get('ContactMessages');
        $pageId = $this->pageId((string)$form['page']['uuid']);
        $message = [
            'name' => $values['name'],
            'email' => $values['email'],
            'phone' => $askPhone && $values['phone'] !== '' ? $values['phone'] : null,
            'message' => $values['message'],
        ];
        $table->saveOrFail($table->newEntity($message + [
            'uuid' => Text::uuid(),
            'page_id' => $pageId,
            'status' => 'new',
            'ip_hash' => $ipHash,
        ], ['accessibleFields' => ['*' => true]]));

        $general = $this->settings->all()['general'];
        $to = (string)($form['settings']['recipient'] ?? '');
        if ($to === '') {
            $to = (string)($general['contact_email'] !== '' ? $general['contact_email'] : $general['support_email']);
        }
        if ($to === '') {
            return;
        }
        $tenant = TenantContextHolder::require();
        $storeName = $general['business_name'] !== ''
            ? (string)$general['business_name']
            : ($tenant->displayName ?? 'Your store');
        $scheme = Configure::read('Auth.urlScheme') === 'http' ? 'http' : 'https';
        $host = $tenant->primaryHost ?? $tenant->host ?? '';
        $mailer = new FormMailer();
        $viaStore = false;
        try {
            $viaStore = StoreTransport::configure($mailer, $this->integrations);
            $mailer->send('contactMessage', [
                $to,
                $storeName,
                $message,
                (string)$form['page']['title'],
                $scheme . '://' . $host . '/admin/forms/messages',
            ]);
        } catch (Throwable $e) {
            // The message is saved; the admin sees it in Forms → Messages.
            Log::error('Contact-form notification could not be sent', [
                'tenant_uuid' => $tenant->uuid,
                'via_store_smtp' => $viaStore,
                'cause' => $e::class,
            ]);
            if ($viaStore) {
                try {
                    $this->integrations->markSendFailure(IntegrationCatalog::SMTP);
                } catch (Throwable) {
                    // Already logged.
                }
            }
        }
    }

    /**
     * @param array<string, string> $values Values.
     * @param array{page: array<string, mixed>, path: string, settings: array<string, mixed>} $form Form.
     * @param string $ipHash IP hash.
     * @return void
     */
    private function saveSubscriber(array $values, array $form, string $ipHash): void
    {
        $table = TableRegistry::getTableLocator()->get('NewsletterSubscribers');
        $email = mb_strtolower($values['email']);
        $consent = mb_substr((string)($form['settings']['consent_text'] ?? ''), 0, 500);
        $row = $table->find()->where(['email' => $email])->first();
        $data = [
            'status' => 'subscribed',
            'consent_text' => $consent,
            'consented_at' => DateTime::now(),
            'source_page_id' => $this->pageId((string)$form['page']['uuid']),
            'ip_hash' => $ipHash,
            'unsubscribed_at' => null,
        ];
        if ($values['name'] !== '') {
            $data['name'] = $values['name'];
        }
        if ($row instanceof EntityInterface) {
            $row->patch($data, ['guard' => false]);
        } else {
            $row = $table->newEntity(
                $data + ['uuid' => Text::uuid(), 'email' => $email],
                ['accessibleFields' => ['*' => true]],
            );
        }
        try {
            $table->saveOrFail($row);
        } catch (Throwable $e) {
            // Two sign-ups for the same address at the same moment: the other one won.
            if ($table->find()->where(['email' => $email])->count() === 0) {
                throw $e;
            }
        }
    }

    /**
     * @param \Cake\Http\ServerRequest $request Request.
     * @param string $type Type.
     * @return array<string, string>
     */
    private static function values(ServerRequest $request, string $type): array
    {
        $get = function (string $key, int $max) use ($request): string {
            $value = $request->getData($key);

            return is_string($value) ? mb_substr(trim(str_replace("\r\n", "\n", $value)), 0, $max + 1) : '';
        };
        if ($type === self::CONTACT) {
            return [
                'name' => $get('name', 100),
                'email' => $get('email', 254),
                'phone' => $get('phone', 40),
                'message' => $get('message', 5000),
            ];
        }

        return ['name' => $get('name', 100), 'email' => $get('email', 254)];
    }

    /**
     * @param array<string, string> $values Values.
     * @param bool $askPhone Phone field shown.
     * @return array<string, string>
     */
    private static function contactErrors(array $values, bool $askPhone): array
    {
        $errors = [];
        $badName = mb_strlen($values['name']) > 100 || preg_match('/[\x00-\x1F\x7F]/', $values['name']);
        if ($values['name'] === '' || $badName) {
            $errors['name'] = 'Enter your name (at most 100 characters).';
        }
        $emailError = self::emailError($values['email']);
        if ($emailError !== null) {
            $errors['email'] = $emailError;
        }
        if ($askPhone && $values['phone'] !== '' && !preg_match('/^\+?[0-9 ()\-.]{5,40}$/', $values['phone'])) {
            $errors['phone'] = 'Enter a phone number with digits, spaces and + ( ) - only.';
        }
        if ($values['message'] === '') {
            $errors['message'] = 'Write your message.';
        } elseif (mb_strlen($values['message']) > 5000) {
            $errors['message'] = 'Use at most 5,000 characters.';
        } elseif (preg_match('/[\x00-\x09\x0B\x0C\x0E-\x1F\x7F]/', $values['message'])) {
            $errors['message'] = 'Remove special control characters.';
        }

        return $errors;
    }

    /**
     * @param array<string, string> $values Values.
     * @param mixed $consent Checkbox.
     * @return array<string, string>
     */
    private static function newsletterErrors(array $values, mixed $consent): array
    {
        $errors = [];
        $emailError = self::emailError($values['email']);
        if ($emailError !== null) {
            $errors['email'] = $emailError;
        }
        $badName = mb_strlen($values['name']) > 100 || preg_match('/[\x00-\x1F\x7F]/', $values['name']);
        if ($values['name'] !== '' && $badName) {
            $errors['name'] = 'Use at most 100 characters.';
        }
        if ($consent !== '1' && $consent !== 'on') {
            $errors['consent'] = 'Tick the box to agree to receive our emails.';
        }

        return $errors;
    }

    /**
     * @param string $email Email.
     * @return string|null
     */
    private static function emailError(string $email): ?string
    {
        if (
            $email === '' || strlen($email) > 254 || preg_match('/[\s\x00-\x1F\x7F]/', $email)
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false
        ) {
            return 'Enter a valid email address.';
        }

        return null;
    }

    /**
     * @param string $uuid Page uuid.
     * @return int|null
     */
    private function pageId(string $uuid): ?int
    {
        $row = TableRegistry::getTableLocator()->get('Pages')->find()
            ->select(['id'])
            ->where(['uuid' => $uuid])
            ->first();

        return $row instanceof EntityInterface ? (int)$row->get('id') : null;
    }

    /**
     * @param string $ip IP address.
     * @return string Keyed hash (the raw IP is never stored).
     */
    public static function ipHash(string $ip): string
    {
        $key = hash('sha256', 'storefront-form-ip|' . (string)Configure::read('Security.salt'), true);

        return hash_hmac('sha256', $ip, $key);
    }
}
