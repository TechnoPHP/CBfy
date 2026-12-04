<?php
declare(strict_types=1);

namespace App\Settings\Integration;

/**
 * Outcome of an integration connection test: ok / failed plus a SAFE message (never credentials,
 * never raw server responses that could echo them).
 */
final class TestResult
{
    /**
     * @param bool $ok Passed.
     * @param string $message Safe, user-facing message.
     */
    public function __construct(public readonly bool $ok, public readonly string $message)
    {
    }

    /**
     * @param string $message Message.
     * @return self
     */
    public static function ok(string $message): self
    {
        return new self(true, $message);
    }

    /**
     * @param string $message Message.
     * @return self
     */
    public static function failed(string $message): self
    {
        return new self(false, mb_substr($message, 0, 255));
    }
}
