<?php
declare(strict_types=1);

namespace App\Cms\Fields;

/**
 * Lookups a field check needs (Phase 06): whether a media id exists (and its kind) and whether a
 * page uuid exists. Lazy: nothing is queried until a field needs it.
 */
final class FieldContext
{
    /**
     * @param callable(int): ?string $mediaKind Kind of a media id (image|logo|favicon), null if missing.
     * @param callable(string): bool $pageExists Whether a page uuid exists (any status).
     */
    public function __construct(
        private readonly mixed $mediaKind,
        private readonly mixed $pageExists,
    ) {
    }

    /**
     * A context that accepts every reference (for checking manifest defaults).
     *
     * @return self
     */
    public static function permissive(): self
    {
        return new self(fn(int $id): string => 'image', fn(string $uuid): bool => true);
    }

    /**
     * @param int $id Media id.
     * @return string|null
     */
    public function mediaKind(int $id): ?string
    {
        return ($this->mediaKind)($id);
    }

    /**
     * @param string $uuid Page uuid.
     * @return bool
     */
    public function pageExists(string $uuid): bool
    {
        return ($this->pageExists)($uuid);
    }
}
