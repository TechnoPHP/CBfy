<?php
declare(strict_types=1);

namespace App\Tenancy;

use InvalidArgumentException;
use Pdp\Domain;
use Pdp\Rules;
use Throwable;

/**
 * Reference implementation of the tenant database naming rule (user decision, Phase 02):
 *
 *   tnt_<websitename>[_N]
 *
 * - websitename = the registrable label WITHOUT the public suffix, using the Public Suffix
 *   List: www.mystore.com -> mystore, mystore.co.in -> mystore, shop.mystore.com -> mystore.
 * - Platform subdomains use the label left of the platform base domain:
 *   alpha.shopify.local -> alpha.
 * - Lowercase; every run of characters outside [a-z0-9] becomes "_": My-Store.com -> my_store.
 * - Clash with an existing name: numeric suffix _2, _3, ... (P2-D1).
 * - Max 64 characters (MySQL database name limit).
 *
 * The name is decided ONCE when the database is created and stored in the registry. It is
 * never re-derived from a request host at runtime. The Onboarding app implements the same
 * rule (docs/REGISTRY_CONTRACT.md).
 */
final class TenantDatabaseNamer
{
    public const PREFIX = 'tnt_';
    public const MAX_DB_NAME = 64;
    public const MAX_USER_NAME = 32;
    public const DB_NAME_PATTERN = '/^tnt_[a-z0-9_]{1,60}$/';
    public const USER_NAME_PATTERN = '/^[a-z0-9_]{1,32}$/';
    public const DEFAULT_PSL_PATH = ROOT . DS . 'resources' . DS . 'psl' . DS . 'public_suffix_list.dat';

    private static ?Rules $defaultRules = null;

    /**
     * @param \Pdp\Rules $rules Public Suffix List rules.
     * @param string|null $platformBaseDomain Normalised platform base domain (e.g. shopify.local).
     */
    public function __construct(
        private readonly Rules $rules,
        private readonly ?string $platformBaseDomain = null,
    ) {
    }

    /**
     * Uses the bundled PSL snapshot (loaded once per process).
     *
     * @param string|null $platformBaseDomain Platform base domain.
     * @return self
     */
    public static function withBundledList(?string $platformBaseDomain): self
    {
        self::$defaultRules ??= Rules::fromPath(self::DEFAULT_PSL_PATH);
        $base = $platformBaseDomain !== null && $platformBaseDomain !== ''
            ? HostNormalizer::normalize($platformBaseDomain)
            : null;

        return new self(self::$defaultRules, $base);
    }

    /**
     * @param string $host Store host (custom domain or platform subdomain).
     * @return string websitename, already sanitised to [a-z0-9_].
     * @throws \InvalidArgumentException When no websitename can be derived.
     */
    public function websiteName(string $host): string
    {
        $normalised = HostNormalizer::normalize($host);
        if ($normalised === null) {
            throw new InvalidArgumentException('Not a valid hostname.');
        }

        $label = null;
        if ($this->platformBaseDomain !== null && str_ends_with($normalised, '.' . $this->platformBaseDomain)) {
            $sub = substr($normalised, 0, -strlen('.' . $this->platformBaseDomain));
            $parts = explode('.', $sub);
            $label = end($parts);
        } else {
            try {
                $label = $this->rules->resolve(Domain::fromIDNA2008($normalised))->secondLevelDomain()->value();
            } catch (Throwable) {
                $label = null;
            }
        }
        if (!is_string($label) || $label === '') {
            throw new InvalidArgumentException('The host has no registrable name (is it a bare public suffix?).');
        }

        $name = trim((string)preg_replace('/[^a-z0-9]+/', '_', strtolower($label)), '_');
        if ($name === '') {
            throw new InvalidArgumentException('The host does not produce a usable database name.');
        }

        return $name;
    }

    /**
     * @param string $host Store host.
     * @param callable(string): bool $isTaken Returns true when a database name is already used
     *   (registry and/or server).
     * @return string Free database name.
     */
    public function databaseName(string $host, callable $isTaken): string
    {
        $name = $this->websiteName($host);
        $room = self::MAX_DB_NAME - strlen(self::PREFIX);

        $candidate = self::PREFIX . rtrim(substr($name, 0, $room), '_');
        if (!$isTaken($candidate)) {
            return $candidate;
        }
        for ($n = 2; $n <= 9999; $n++) {
            $suffix = '_' . $n;
            $candidate = self::PREFIX . rtrim(substr($name, 0, $room - strlen($suffix)), '_') . $suffix;
            if (!$isTaken($candidate)) {
                return $candidate;
            }
        }

        throw new InvalidArgumentException('No free database name for this host.');
    }

    /**
     * MySQL account names for a tenant database (each <= 32 chars, deterministic).
     *
     * Short names: <db_name>_app / <db_name>_mig. Names longer than 28 characters are cut
     * to 23 and given a 4-hex hash of the full name so two long names cannot collide.
     *
     * @param string $dbName Tenant database name.
     * @return array{app: string, migrator: string}
     */
    public static function userNames(string $dbName): array
    {
        $base = strlen($dbName) <= self::MAX_USER_NAME - 4
            ? $dbName
            : substr($dbName, 0, 23) . '_' . substr(hash('sha256', $dbName), 0, 4);

        return ['app' => $base . '_app', 'migrator' => $base . '_mig'];
    }
}
