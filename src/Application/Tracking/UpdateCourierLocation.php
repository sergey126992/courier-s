<?php

declare(strict_types=1);

namespace App\Application\Tracking;

use App\Application\Dispatch\Port\CourierShiftRepository;
use App\Application\Shared\Port\Clock;
use App\Application\Tracking\Port\PositionCacheInvalidator;
use App\Application\Tracking\Port\PositionStore;
use App\Domain\Geography\Coordinates;
use App\Domain\Tracking\TrackingPoint;
use App\Domain\Tracking\TrackingRules;

/**
 * Heartbeat позиции курьера (FR-TRK-113, FR-TRK-114).
 *
 * Разрешён при открытой смене независимо от назначения: обновляется только
 * последняя позиция курьера, история геоточек не пишется.
 */
final readonly class UpdateCourierLocation
{
    public function __construct(
        private CourierShiftRepository $shifts,
        private PositionStore $positions,
        private PositionCacheInvalidator $cache,
        private TrackingRules $rules,
        private Clock $clock,
    ) {
    }

    /**
     * @throws \App\Domain\Dispatch\Exception\CourierShiftNotOpen   у курьера нет открытой смены
     * @throws \App\Domain\Tracking\Exception\TrackingPointInFuture время в будущем сверх допуска
     */
    public function __invoke(string $courierId, Coordinates $coordinates, ?\DateTimeImmutable $recordedAt = null): \DateTimeImmutable
    {
        $this->rules->assertShiftOpen(null !== $this->shifts->findOpenByCourier($courierId), $courierId);

        $now = $this->clock->now();
        $point = new TrackingPoint($coordinates, $recordedAt ?? $now);
        $this->rules->assertNotFromFuture($point, $now);

        $this->positions->upsertForCourier($courierId, $point->position());
        $this->cache->invalidateCourier($courierId);

        return $point->recordedAt();
    }
}
