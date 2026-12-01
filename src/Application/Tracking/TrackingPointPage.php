<?php

declare(strict_types=1);

namespace App\Application\Tracking;

/**
 * Страница ленты геоточек: порядок устойчив — время точки и идентификатор (FR-TRK-127).
 */
final readonly class TrackingPointPage
{
    /**
     * @param list<TrackingPointView> $points
     */
    public function __construct(
        public array $points,
        public bool $hasMore,
        public ?string $nextCursor,
    ) {
    }
}
