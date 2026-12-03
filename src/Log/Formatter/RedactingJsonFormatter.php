<?php
declare(strict_types=1);

namespace App\Log\Formatter;

use App\Core\RequestContext;
use App\Tenancy\TenantContextHolder;
use Cake\Log\Formatter\AbstractFormatter;
use DateTimeImmutable;
use JsonSerializable;
use Stringable;
use Throwable;

/**
 * One JSON object per line: ts, level, message, request_id, channel, context.
 *
 * Context values whose KEY looks sensitive are replaced with "[REDACTED]" at any
 * depth. Message text is NOT inspected: never interpolate secrets into messages.
 * Cake's built-in JsonFormatter is not used because it drops the context entirely.
 */
class RedactingJsonFormatter extends AbstractFormatter
{
    public const REDACTED = '[REDACTED]';

    /**
     * Case-insensitive substrings; a context key containing any of them is redacted.
     */
    private const SENSITIVE_KEY_PARTS = [
        'password', 'passwd', 'secret', 'token', 'authorization', 'cookie',
        'api_key', 'apikey', 'private_key', 'salt', 'card_number', 'cardnumber', 'cvv', 'cvc', 'ssn',
        // Phase 02: tenant DB credentials (encrypted or not) and signing material.
        'credential', 'ciphertext', '_enc', 'signature',
    ];

    private const MAX_DEPTH = 6;

    /**
     * @var array<string, mixed>
     */
    protected array $_defaultConfig = [
        'dateFormat' => 'Y-m-d\TH:i:s.vP',
        'appendNewline' => true,
        'channel' => 'app',
    ];

    /**
     * @param mixed $level Log level.
     * @param string $message Message.
     * @param array<string, mixed> $context Context.
     * @return string
     */
    public function format(mixed $level, string $message, array $context = []): string
    {
        unset($context['scope']);
        $record = [
            'ts' => (new DateTimeImmutable())->format($this->_config['dateFormat']),
            'level' => (string)$level,
            'message' => $message,
            'request_id' => RequestContext::requestId(),
            'channel' => $this->_config['channel'],
        ];
        $tenant = TenantContextHolder::current();
        if ($tenant !== null) {
            $record['tenant_uuid'] = $tenant->uuid;
        }
        if ($context !== []) {
            $record['context'] = self::redact($context);
        }

        $json = json_encode(
            $record,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
                | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR,
        );
        $json = $json === false ? '{"level":"error","message":"log record could not be encoded"}' : $json;

        return $this->_config['appendNewline'] ? $json . "\n" : $json;
    }

    /**
     * @param array<mixed> $data Context data.
     * @param int $depth Current depth.
     * @return array<mixed>
     */
    public static function redact(array $data, int $depth = 0): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && self::isSensitiveKey($key)) {
                $out[$key] = self::REDACTED;
                continue;
            }
            $out[$key] = self::normalise($value, $depth);
        }

        return $out;
    }

    /**
     * Is sensitive key.
     *
     * @param string $key Key.
     * @return bool
     */
    public static function isSensitiveKey(string $key): bool
    {
        $key = strtolower($key);
        foreach (self::SENSITIVE_KEY_PARTS as $part) {
            if (str_contains($key, $part)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Normalise.
     *
     * @param mixed $value Value.
     * @param int $depth Depth.
     * @return mixed
     */
    private static function normalise(mixed $value, int $depth): mixed
    {
        if ($depth >= self::MAX_DEPTH) {
            return '[MAX_DEPTH]';
        }
        if (is_array($value)) {
            return self::redact($value, $depth + 1);
        }
        if ($value instanceof Throwable) {
            return ['class' => $value::class, 'message' => $value->getMessage(), 'code' => $value->getCode()];
        }
        if ($value instanceof JsonSerializable) {
            $serialised = $value->jsonSerialize();

            return is_array($serialised) ? self::redact($serialised, $depth + 1) : $serialised;
        }
        if ($value instanceof Stringable) {
            return (string)$value;
        }
        if (is_object($value)) {
            return '[object ' . $value::class . ']';
        }
        if (is_resource($value)) {
            return '[resource]';
        }

        return $value;
    }
}
