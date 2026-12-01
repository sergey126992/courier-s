<?php

declare(strict_types=1);

namespace App\Application\Tracking;

use App\Domain\Tracking\TrackingPointSource;

/**
 * Строка ленты геоточек в ответе трекинга.
 */
final readonly class TrackingPointView
{
    public function __construct(
        public float $latitude,
        public float $longitude,
        public \DateTimeImmutable $recordedAt,
        public TrackingPointSource $source,
    ) {
    }
}
