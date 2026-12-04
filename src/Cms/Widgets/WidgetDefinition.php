<?php
declare(strict_types=1);

namespace App\Cms\Widgets;

/**
 * One page-builder widget (Phase 06, plan §4): storefront/widgets/<type>/widget.json + template.php.
 */
final class WidgetDefinition
{
    public const CATEGORIES = [
        'basic' => 'Basic',
        'marketing' => 'Marketing',
        'store' => 'Store',
        'products' => 'Products',
    ];

    /**
     * @param string $type Type (folder name).
     * @param string $name Display name.
     * @param string $category One of CATEGORIES.
     * @param string $icon Bootstrap-icons name (admin only).
     * @param string $description Short description.
     * @param string|null $requires Data the widget needs that may not exist yet (products|reviews).
     * @param array<string, array<string, mixed>> $fields Settings schema.
     * @param string $template Absolute path of template.php.
     */
    public function __construct(
        public readonly string $type,
        public readonly string $name,
        public readonly string $category,
        public readonly string $icon,
        public readonly string $description,
        public readonly ?string $requires,
        public readonly array $fields,
        public readonly string $template,
    ) {
    }

    /**
     * @param bool $available Whether its data exists (requires is satisfied).
     * @return array<string, mixed> Safe description for the admin API.
     */
    public function toArray(bool $available): array
    {
        return [
            'type' => $this->type,
            'name' => $this->name,
            'category' => $this->category,
            'icon' => $this->icon,
            'description' => $this->description,
            'requires' => $this->requires,
            'available' => $available,
            'fields' => $this->fields,
        ];
    }
}
