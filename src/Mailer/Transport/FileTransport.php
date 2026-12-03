<?php
declare(strict_types=1);

namespace App\Mailer\Transport;

use Cake\Mailer\AbstractTransport;
use Cake\Mailer\Message;
use RuntimeException;

/**
 * Development mail transport (Phase 03): writes every message as an RFC 822 `.eml` file into
 * `path` (default tmp/mail/) instead of sending it. Open the file in any mail client, or read
 * it as text, to follow invitation / password reset / verification links locally.
 *
 * Never use in production (MAIL_TRANSPORT=smtp there). Files contain live single-use links.
 */
class FileTransport extends AbstractTransport
{
    /**
     * @var array<string, mixed>
     */
    protected array $_defaultConfig = [
        'path' => null,
    ];

    /**
     * @param \Cake\Mailer\Message $message Message.
     * @return array{headers: string, message: string}
     */
    public function send(Message $message): array
    {
        $this->checkRecipient($message);

        $path = (string)($this->getConfig('path') ?? TMP . 'mail' . DIRECTORY_SEPARATOR);
        if (!is_dir($path) && !mkdir($path, 0700, true) && !is_dir($path)) {
            throw new RuntimeException('Cannot create the mail directory.');
        }

        $headers = $message->getHeadersString(
            ['from', 'sender', 'replyTo', 'readReceipt', 'returnPath', 'to', 'cc', 'bcc', 'subject'],
        );
        $body = implode("\r\n", $message->getBody());
        $file = rtrim($path, '/\\') . DIRECTORY_SEPARATOR
            . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.eml';
        if (file_put_contents($file, $headers . "\r\n\r\n" . $body) === false) {
            throw new RuntimeException('Cannot write the mail file.');
        }

        return ['headers' => $headers, 'message' => $body];
    }
}
