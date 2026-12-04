<?php
declare(strict_types=1);

namespace App\Cms\Render;

/**
 * Phase 06: there is no catalog yet, so product, category and review widgets get no data.
 * Replaced by the Phase 07 catalog implementation.
 */
final class NoCatalogFeed implements CatalogFeed
{
    /**
     * @inheritDoc
     */
    public function products(array $source): array
    {
        return [];
    }

    /**
     * @inheritDoc
     */
    public function categories(?string $parent, int $count): array
    {
        return [];
    }

    /**
     * @inheritDoc
     */
    public function reviews(int $count, int $minRating): array
    {
        return [];
    }
}
