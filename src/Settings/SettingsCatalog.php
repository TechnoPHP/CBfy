<?php
declare(strict_types=1);

namespace App\Settings;

use DateTimeZone;
use Locale;
use ResourceBundle;

/**
 * Store settings defined in code (Phase 04): groups, keys, types, defaults and the option lists
 * the admin picks from. Only these keys can be stored (site_settings); nothing secret goes here.
 *
 * Approved defaults (PHASE_04_PLAN.md §9): en_IN / Asia/Kolkata / INR.
 */
final class SettingsCatalog
{
    public const LOCALES = [
        'en_IN', 'en_US', 'en_GB', 'en_AU', 'en_CA', 'en_SG', 'en_AE', 'hi_IN', 'bn_IN', 'ta_IN', 'te_IN',
        'mr_IN', 'gu_IN', 'kn_IN', 'ml_IN', 'pa_IN', 'fr_FR', 'de_DE', 'es_ES', 'it_IT', 'nl_NL', 'pt_BR',
        'ar_AE', 'ja_JP', 'zh_CN',
    ];

    public const STOREFRONT_STATUSES = ['open', 'maintenance'];

    /**
     * Active ISO 4217 currencies (ICU names; ICU alone also lists historical ones like DEM).
     */
    public const CURRENCIES = [
        'AED', 'AFN', 'ALL', 'AMD', 'ANG', 'AOA', 'ARS', 'AUD', 'AWG', 'AZN', 'BAM', 'BBD', 'BDT', 'BGN', 'BHD',
        'BIF', 'BMD', 'BND', 'BOB', 'BRL', 'BSD', 'BTN', 'BWP', 'BYN', 'BZD', 'CAD', 'CDF', 'CHF', 'CLP', 'CNY',
        'COP', 'CRC', 'CUP', 'CVE', 'CZK', 'DJF', 'DKK', 'DOP', 'DZD', 'EGP', 'ERN', 'ETB', 'EUR', 'FJD', 'FKP',
        'GBP', 'GEL', 'GHS', 'GIP', 'GMD', 'GNF', 'GTQ', 'GYD', 'HKD', 'HNL', 'HTG', 'HUF', 'IDR', 'ILS', 'INR',
        'IQD', 'IRR', 'ISK', 'JMD', 'JOD', 'JPY', 'KES', 'KGS', 'KHR', 'KMF', 'KPW', 'KRW', 'KWD', 'KYD', 'KZT',
        'LAK', 'LBP', 'LKR', 'LRD', 'LSL', 'LYD', 'MAD', 'MDL', 'MGA', 'MKD', 'MMK', 'MNT', 'MOP', 'MRU', 'MUR',
        'MVR', 'MWK', 'MXN', 'MYR', 'MZN', 'NAD', 'NGN', 'NIO', 'NOK', 'NPR', 'NZD', 'OMR', 'PAB', 'PEN', 'PGK',
        'PHP', 'PKR', 'PLN', 'PYG', 'QAR', 'RON', 'RSD', 'RUB', 'RWF', 'SAR', 'SBD', 'SCR', 'SDG', 'SEK', 'SGD',
        'SHP', 'SLE', 'SOS', 'SRD', 'SSP', 'STN', 'SVC', 'SYP', 'SZL', 'THB', 'TJS', 'TMT', 'TND', 'TOP', 'TRY',
        'TTD', 'TWD', 'TZS', 'UAH', 'UGX', 'USD', 'UYU', 'UZS', 'VES', 'VND', 'VUV', 'WST', 'XAF', 'XCD', 'XOF',
        'XPF', 'YER', 'ZAR', 'ZMW', 'ZWL',
    ];

    /**
     * @return array<string, array<string, array{type: string, default: mixed, label: string, max?: int, required?: bool, options?: string}>>
     */
    public static function definitions(): array
    {
        return [
            'general' => [
                'business_name' => ['type' => 'string', 'default' => '', 'label' => 'Business name', 'max' => 150],
                'legal_name' => ['type' => 'string', 'default' => '', 'label' => 'Legal name', 'max' => 150],
                'contact_email' => ['type' => 'email', 'default' => '', 'label' => 'Contact email'],
                'contact_phone' => ['type' => 'phone', 'default' => '', 'label' => 'Contact phone'],
                'support_email' => ['type' => 'email', 'default' => '', 'label' => 'Support email'],
                'support_phone' => ['type' => 'phone', 'default' => '', 'label' => 'Support phone'],
                'website' => ['type' => 'url', 'default' => '', 'label' => 'Website'],
            ],
            'regional' => [
                'locale' => [
                    'type' => 'enum',
                    'default' => 'en_IN',
                    'label' => 'Language and format',
                    'options' => 'locales',
                    'required' => true,
                ],
                'timezone' => [
                    'type' => 'enum',
                    'default' => 'Asia/Kolkata',
                    'label' => 'Time zone',
                    'options' => 'timezones',
                    'required' => true,
                ],
                'currency' => [
                    'type' => 'enum',
                    'default' => 'INR',
                    'label' => 'Default currency',
                    'options' => 'currencies',
                    'required' => true,
                ],
            ],
            'storefront' => [
                'status' => [
                    'type' => 'enum',
                    'default' => 'open',
                    'label' => 'Storefront status',
                    'options' => 'storefront_statuses',
                    'required' => true,
                ],
                'maintenance_message' => [
                    'type' => 'text',
                    'default' => "We're updating our store and will be back shortly.",
                    'label' => 'Maintenance message',
                    'max' => 500,
                ],
            ],
        ];
    }

    /**
     * @param string $name Option list name.
     * @return array<string, string> value => label
     */
    public static function options(string $name): array
    {
        static $cache = [];
        if (isset($cache[$name])) {
            return $cache[$name];
        }

        return $cache[$name] = match ($name) {
            'locales' => self::locales(),
            'timezones' => array_combine(DateTimeZone::listIdentifiers(), DateTimeZone::listIdentifiers()),
            'currencies' => self::currencies(),
            'countries' => self::countries(),
            'storefront_statuses' => ['open' => 'Open', 'maintenance' => 'Maintenance'],
            default => [],
        };
    }

    /**
     * @return array<string, string>
     */
    private static function locales(): array
    {
        $out = [];
        foreach (self::LOCALES as $code) {
            $out[$code] = (string)Locale::getDisplayName($code, 'en');
        }

        return $out;
    }

    /**
     * Active ISO 4217 currencies with their ICU names.
     *
     * @return array<string, string>
     */
    private static function currencies(): array
    {
        $bundle = ResourceBundle::create('en', 'ICUDATA-curr');
        $names = $bundle !== null ? $bundle['Currencies'] : null;
        $out = [];
        foreach (self::CURRENCIES as $code) {
            $data = $names instanceof ResourceBundle ? $names[$code] : null;
            $name = $data instanceof ResourceBundle ? (string)$data[1] : $code;
            $out[$code] = $code . ' — ' . $name;
        }

        return $out;
    }

    /**
     * ISO 3166-1 alpha-2 countries from ICU.
     *
     * @return array<string, string>
     */
    private static function countries(): array
    {
        $out = [];
        $bundle = ResourceBundle::create('en', 'ICUDATA-region');
        $countries = $bundle !== null ? $bundle['Countries'] : null;
        if ($countries instanceof ResourceBundle) {
            foreach ($countries as $code => $name) {
                $special = in_array($code, ['ZZ', 'EU', 'EZ', 'UN', 'QO'], true);
                if (preg_match('/^[A-Z]{2}$/', (string)$code) && !$special) {
                    $out[(string)$code] = (string)$name;
                }
            }
        }
        asort($out);

        return $out;
    }
}
