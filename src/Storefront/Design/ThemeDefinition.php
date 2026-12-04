<?php
declare(strict_types=1);

namespace App\Storefront\Design;

/**
 * One platform theme (Phase 05): a color combination with fonts, from storefront/themes/<code>.json
 * or from a layout's own themes/ folder.
 */
final class ThemeDefinition
{
    /**
     * @param string $code Code.
     * @param string $name Display name.
     * @param string $description Description.
     * @param array<string, string|int> $tokens Resolved tokens (fallbacks and defaults filled in).
     * @param string|null $layoutCode Layout that ships this theme (only for that layout); null = shared.
     */
    public function __construct(
        public readonly string $code,
        public readonly string $name,
        public readonly string $description,
        public readonly array $tokens,
        public readonly ?string $layoutCode = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'source' => 'platform',
            'ref' => $this->code,
            'code' => $this->code,
            'name' => $this->name,
            'description' => $this->description,
            'tokens' => $this->tokens,
            'layout' => $this->layoutCode,
            'contrast_warnings' => ThemeTokens::contrastWarnings($this->tokens),
        ];
    }
}
