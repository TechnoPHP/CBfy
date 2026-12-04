<?php
declare(strict_types=1);

namespace App\Storefront\Design;

/**
 * One platform layout (Phase 05): a design structure shipped as code in storefront/layouts/<code>/.
 */
final class LayoutDefinition
{
    /**
     * @param string $code Code (folder name).
     * @param string $name Display name.
     * @param string $version Manifest version (semver).
     * @param string $description Description.
     * @param list<string> $features Short feature list for the layout card.
     * @param list<string>|null $allowedThemes Platform theme codes this layout accepts; null = all.
     * @param array<string, array{label: string, fields: array<string, array<string, mixed>>}> $settings Settings schema.
     * @param string $directory Absolute folder path (templates/, styles/).
     */
    public function __construct(
        public readonly string $code,
        public readonly string $name,
        public readonly string $version,
        public readonly string $description,
        public readonly array $features,
        public readonly ?array $allowedThemes,
        public readonly array $settings,
        public readonly string $directory,
    ) {
    }

    /**
     * Whether a theme (by its platform code, or a custom theme's base code) suits this layout.
     *
     * @param string $platformThemeCode Platform theme code.
     * @return bool
     */
    public function allowsTheme(string $platformThemeCode): bool
    {
        return $this->allowedThemes === null || in_array($platformThemeCode, $this->allowedThemes, true);
    }

    /**
     * @return array<string, mixed> Safe description for the admin API.
     */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'name' => $this->name,
            'version' => $this->version,
            'description' => $this->description,
            'features' => $this->features,
            'themes' => $this->allowedThemes ?? 'all',
            'settings' => $this->settings,
        ];
    }
}
