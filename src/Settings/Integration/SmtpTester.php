<?php
declare(strict_types=1);

namespace App\Settings\Integration;

use Cake\Mailer\Mailer;
use Cake\Mailer\Transport\SmtpTransport;
use SensitiveParameter;
use Throwable;

/**
 * SMTP connection test (Phase 04): connect, start TLS if chosen, authenticate, disconnect.
 * With a recipient, also sends a short test email. Messages are mapped to safe text; raw server
 * responses (which can echo usernames) are never returned.
 */
class SmtpTester implements IntegrationTester
{
    /**
     * Cake SmtpTransport configuration for store SMTP settings (also used to send store emails).
     *
     * @param array<string, mixed> $settings Settings.
     * @param array<string, string> $secrets Secrets.
     * @return array<string, mixed>
     */
    public static function transportConfig(array $settings, #[SensitiveParameter] array $secrets): array
    {
        $encryption = (string)($settings['encryption'] ?? 'starttls');
        $host = (string)($settings['host'] ?? '');
        $username = (string)($settings['username'] ?? '');

        return [
            'className' => SmtpTransport::class,
            'host' => ($encryption === 'tls' ? 'ssl://' : '') . $host,
            'port' => (int)($settings['port'] ?? 587),
            'timeout' => 10,
            'username' => $username === '' ? null : $username,
            'password' => $username === '' ? null : ($secrets['password'] ?? null),
            'client' => null,
            'tls' => $encryption === 'starttls',
        ];
    }

    /**
     * @param string $tenantUuid Store uuid.
     * @param array<string, mixed> $settings Settings.
     * @param array<string, string> $secrets Secrets.
     * @param string|null $recipient Optional recipient.
     * @return \App\Settings\Integration\TestResult
     */
    public function test(
        string $tenantUuid,
        array $settings,
        #[SensitiveParameter] array $secrets,
        ?string $recipient,
    ): TestResult {
        $host = (string)($settings['host'] ?? '');
        $port = (int)($settings['port'] ?? 0);
        $transport = $this->transport(self::transportConfig($settings, $secrets));
        try {
            $transport->connect();
            $transport->disconnect();
        } catch (Throwable $e) {
            return TestResult::failed(self::describe($e, $host, $port));
        }
        if ($recipient === null) {
            return TestResult::ok("Connected to {$host}:{$port} and signed in.");
        }
        try {
            $mailer = new Mailer();
            $mailer->setTransport($transport);
            $mailer->setFrom((string)$settings['from_email'], (string)($settings['from_name'] ?? ''))
                ->setTo($recipient)
                ->setSubject('Test email from your store')
                ->deliver('This is a test email. Your store can send email through this SMTP server.');
        } catch (Throwable $e) {
            return TestResult::failed(
                'Signed in, but the test email could not be sent: ' . self::describe($e, $host, $port),
            );
        }

        return TestResult::ok("Connected to {$host}:{$port}, signed in and sent a test email to {$recipient}.");
    }

    /**
     * Test seam.
     *
     * @param array<string, mixed> $config Transport config.
     * @return \Cake\Mailer\Transport\SmtpTransport
     */
    protected function transport(#[SensitiveParameter] array $config): SmtpTransport
    {
        unset($config['className']);

        return new SmtpTransport($config);
    }

    /**
     * @param \Throwable $e Error.
     * @param string $host Host.
     * @param int $port Port.
     * @return string Safe message.
     */
    public static function describe(Throwable $e, string $host, int $port): string
    {
        $text = strtolower($e->getMessage() . ' ' . ($e->getPrevious()?->getMessage() ?? ''));

        return match (true) {
            str_contains($text, 'unable to connect'),
            str_contains($text, 'timed out'),
            str_contains($text, 'connection refused')
                => "Could not connect to {$host}:{$port}. Check the host, port and firewall.",
            str_contains($text, 'crypto'), str_contains($text, 'ssl'), str_contains($text, 'tls')
                => 'The secure connection (TLS) failed. Check the encryption setting and port.',
            str_contains($text, 'password'), str_contains($text, 'username'), str_contains($text, 'auth')
                => 'The mail server refused the sign-in. Check the username and password.',
            default => 'The mail server rejected the connection.',
        };
    }
}
