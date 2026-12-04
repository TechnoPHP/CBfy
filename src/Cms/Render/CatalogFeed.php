<?php
declare(strict_types=1);

namespace App\Cms\Render;

/**
 * Data for the product, category and review widgets (Phase 06, P6-D10).
 *
 * Phase 06 has no catalog, so NoCatalogFeed returns nothing and those widgets render nothing on
 * the public storefront (previews show labelled samples). Phase 07 implements this interface over
 * the real catalog; Phase 06 never creates a product model of its own.
 */
interface CatalogFeed
{
    /**
     * @param array{source: string, count: int, category: string|null} $source Which products.
     * @return list<array{name: string, url: string, price: string, image: array{url: string, alt: string}|null, badge: string|null}>
     */
    public function products(array $source): array;

    /**
     * @param string|null $parent Category address (null = top categories).
     * @param int $count How many.
     * @return list<array{name: string, url: string, image: array{url: string, alt: string}|null}>
     */
    public function categories(?string $parent, int $count): array;

    /**
     * @param int $count How many.
     * @param int $minRating Lowest rating.
     * @return list<array{author: string, rating: int, text: string, product: string, url: string}>
     */
    public function reviews(int $count, int $minRating): array;
}
