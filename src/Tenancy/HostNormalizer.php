<?php
declare(strict_types=1);

namespace App\Tenancy;

/**
 * Normalises a Host header (or a domain from the registry) into the form stored in
 * `tenant_domains.host`: lowercase, ASCII (punycode), no port, no trailing dot.
 *
 * Returns null for anything that is not a valid DNS hostname: IP literals, empty
 * labels, underscores, over-long names, etc. Invalid hosts are never looked up.
 */
final class HostNormalizer
{
    private const LABEL = '/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/';

    /**
     * @param string $raw Raw host, possibly with port.
     * @return string|null
     */
    public static function normalize(string $raw): ?string
    {
        $host = strtolower(trim($raw));
        if ($host === '' || strlen($host) > 300 || str_starts_with($host, '[')) {
            return null;
        }
        if (preg_match('/^(.+):(\d{1,5})$/', $host, $m)) {
            $host = $m[1];
        }
        $host = rtrim($host, '.');
        if ($host === '' || filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return null;
        }
        if (preg_match('/[^\x20-\x7e]/', $host)) {
            $ascii = idn_to_ascii($host, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46);
            if ($ascii === false) {
                return null;
            }
            $host = strtolower($ascii);
        }
        if (strlen($host) > 253) {
            return null;
        }
        foreach (explode('.', $host) as $label) {
            if (!preg_match(self::LABEL, $label)) {
                return null;
            }
        }

        return $host;
    }
}
