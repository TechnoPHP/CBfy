<?php
declare(strict_types=1);

namespace App\Storefront;

use App\Cms\Menu\MenuService;
use App\Settings\AddressService;
use App\Settings\SettingsCatalog;
use App\Settings\SettingsService;
use App\Storefront\Design\DesignCatalog;
use App\Storefront\Design\LayoutDefinition;
use App\Storefront\Design\LayoutSettingsValidator;
use App\Storefront\Design\StorefrontAssetService;
use App\Storefront\Design\ThemeTokens;
use App\Tenancy\TenantContextHolder;

/**
 * Builds what a storefront page needs (Phase 05): the store profile from Phase 04 settings, the
 * primary address, and the design (layout, layout settings, theme tokens as CSS variables, image
 * URLs). Every value passed to templates is validated data; templates escape text on output.
 */
class StorefrontRenderer
{
    /**
     * @param \App\Storefront\Design\DesignCatalog $catalog Catalog.
     * @param \App\Settings\SettingsService $settings Settings.
     * @param \App\Settings\AddressService $addresses Addresses.
     * @param \App\Storefront\Design\StorefrontAssetService $assets Assets.
     * @param \App\Cms\Menu\MenuService|null $menus Menus (Phase 06); null = automatic navigation only.
     */
    public function __construct(
        private readonly DesignCatalog $catalog,
        private readonly SettingsService $settings,
        private readonly AddressService $addresses,
        private readonly StorefrontAssetService $assets,
        private readonly ?MenuService $menus = null,
    ) {
    }

    /**
     * @param array<string, mixed> $design A design from DesignService (live, version, draft or combination).
     * @return \App\Storefront\Design\LayoutDefinition
     */
    public function layoutFor(array $design): LayoutDefinition
    {
        $layout = $this->catalog->layout((string)$design['layout_code']);
        assert($layout instanceof LayoutDefinition);

        return $layout;
    }

    /**
     * @param array<string, mixed> $design Design.
     * @param bool $sample Staff preview (sample categories in the main menu while there are none).
     * @return array<string, mixed> View variables.
     */
    public function viewVars(array $design, bool $sample = false): array
    {
        $layout = $this->layoutFor($design);
        $all = $this->settings->all();
        $tenant = TenantContextHolder::require();
        $general = $all['general'];
        $name = $general['business_name'] !== ''
            ? (string)$general['business_name']
            : ($tenant->displayName ?? 'Our store');
        $locale = (string)$all['regional']['locale'];

        /** @var array<string, array<string, mixed>> $settings */
        $settings = $design['layout_settings'];
        $urls = $this->assets->urls(LayoutSettingsValidator::assetIds($layout->settings, $settings));
        $logoId = $settings['brand']['logo'] ?? null;
        $faviconId = $settings['brand']['favicon'] ?? null;
        $countries = SettingsCatalog::options('countries');
        $withCountry = fn(array $location): array => $location + [
            'country_name' => $countries[(string)$location['country_code']] ?? (string)$location['country_code'],
        ];
        $locations = $this->addresses->storefront();
        // Phase 06 (CR-03): the store's main menu (any depth); without a saved menu, the automatic
        // navigation of Phase 05 (Home, plus "Our stores" when it has locations).
        $navigation = $this->menus?->render('header', $sample);
        if ($navigation === null) {
            $navigation = [['label' => 'Home', 'href' => '/', 'new_tab' => false, 'children' => []]];
            if ($locations['locator'] !== []) {
                $navigation[] = ['label' => 'Our stores', 'href' => '/stores', 'new_tab' => false, 'children' => []];
            }
        }
        $footerMenu = $this->menus?->render('footer', $sample) ?? [];

        return [
            'store' => [
                'name' => $name,
                'contact_email' => (string)$general['contact_email'],
                'contact_phone' => (string)$general['contact_phone'],
                'support_email' => (string)$general['support_email'],
                'support_phone' => (string)$general['support_phone'],
                'currency' => (string)$all['regional']['currency'],
                'locale' => $locale,
                'lang' => str_replace('_', '-', $locale),
                'maintenance_message' => (string)$all['storefront']['maintenance_message'],
            ],
            'timezone' => (string)$all['regional']['timezone'],
            // Addendum A (P5-D10): the locations the store admin chose for the footer / locator.
            'footerLocations' => array_map($withCountry, $locations['footer']),
            'locatorLocations' => array_map($withCountry, $locations['locator']),
            'layoutCode' => $layout->code,
            'settings' => $settings,
            'tokens' => $design['tokens'],
            'themeCss' => ThemeTokens::css($design['tokens']),
            'logoUrl' => is_int($logoId) ? ($urls[$logoId] ?? null) : null,
            'faviconUrl' => is_int($faviconId) ? ($urls[$faviconId] ?? null) : null,
            'navigation' => $navigation,
            'footerMenu' => $footerMenu,
            'socialNetworks' => LayoutSettingsValidator::SOCIAL_NETWORKS,
        ];
    }
}
