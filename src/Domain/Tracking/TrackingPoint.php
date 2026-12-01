<?php

declare(strict_types=1);

namespace App\Domain\Tracking;

use App\Domain\Geography\Coordinates;

/**
 * Геоточка маршрута (FR-TRK-101…107).
 *
 * Точка неизменяема: попадая в ленту, она не переписывается и не удаляется.
 * Валидность координат обеспечивает `Coordinates`, время проверяет
 * `TrackingRules` — точка не знает про «сейчас» и про соседние точки.
 */
final readonly class TrackingPoint
{
    public function __construct(
        private Coordinates $coordinates,
        private \DateTimeImmutable $recordedAt,
        private TrackingPointSource $source = TrackingPointSource::Courier,
    ) {
    }

    public function coordinates(): Coordinates
    {
        return $this->coordinates;
    }

    public function recordedAt(): \DateTimeImmutable
    {
        return $this->recordedAt;
    }

    public function source(): TrackingPointSource
    {
        return $this->source;
    }

    /**
     * Позиция точки в форме read-модели.
     */
    public function position(): Position
    {
        return new Position($this->coordinates, $this->recordedAt);
    }
}
