<?php
declare(strict_types=1);

namespace App\Cms\Menu;

/**
 * Labelled sample categories, three levels deep, shown ONLY in staff previews while the store has
 * no categories (Phase 06, CR-03), so the mega menu and the phone drawer can be checked before
 * Phase 07. Never used on the public storefront.
 */
final class SampleCategories implements MenuSource
{
    /**
     * @inheritDoc
     */
    public function items(): array
    {
        $leaf = fn(string $label): array => ['label' => $label, 'href' => '#', 'children' => []];
        $node = fn(string $label, array $children): array => [
            'label' => $label,
            'href' => '#',
            'children' => $children,
        ];

        return [
            $node('Sample: Women', [
                $node('Clothing', [$leaf('Dresses'), $leaf('Tops'), $leaf('Jeans')]),
                $node('Footwear', [$leaf('Sneakers'), $leaf('Sandals')]),
                $node('Accessories', [$leaf('Bags'), $leaf('Jewellery')]),
            ]),
            $node('Sample: Men', [
                $node('Clothing', [
                    $node('Shirts', [$leaf('Formal'), $leaf('Casual')]),
                    $leaf('T-shirts'),
                    $leaf('Trousers'),
                ]),
                $node('Footwear', [$leaf('Boots'), $leaf('Sneakers')]),
            ]),
            $node('Sample: Home', [
                $node('Kitchen', [$leaf('Cookware'), $leaf('Storage')]),
                $node('Decor', [$leaf('Lamps'), $leaf('Cushions')]),
            ]),
        ];
    }
}
