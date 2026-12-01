<?php

declare(strict_types=1);

namespace App\Domain\Tracking;

use App\Domain\Dispatch\Exception\CourierShiftNotOpen;
use App\Domain\Tracking\Exception\TrackingPointInFuture;
use App\Domain\Tracking\Exception\TrackingPointOutOfSequence;

/**
 * Правила приёма геоточек (FR-TRK-104, FR-TRK-105).
 *
 * Отдельный доменный сервис: точка не знает ни про «сейчас», ни про предыдущую
 * точку назначения, поэтому правила проверяются здесь и тестируются без базы.
 */
final readonly class TrackingRules
{
    public function __construct(
        private int $futureToleranceSeconds,
    ) {
    }

    /**
     * @throws TrackingPointInFuture время точки в будущем сверх допуска
     */
    public function assertNotFromFuture(TrackingPoint $point, \DateTimeImmutable $now): void
    {
        $limit = $now->modify(\sprintf('+%d seconds', $this->futureToleranceSeconds));

        if ($point->recordedAt() > $limit) {
            throw TrackingPointInFuture::because($point->recordedAt(), $limit);
        }
    }

    /**
     * @throws TrackingPointOutOfSequence точка не позже предыдущей
     */
    public function assertInSequence(TrackingPoint $point, ?TrackingPoint $previous): void
    {
        if (null === $previous) {
            return;
        }

        if ($point->recordedAt() <= $previous->recordedAt()) {
            throw TrackingPointOutOfSequence::because($point->recordedAt(), $previous->recordedAt());
        }
    }

    /**
     * Heartbeat требует открытой смены (FR-TRK-114).
     *
     * @throws CourierShiftNotOpen у курьера нет открытой смены
     */
    public function assertShiftOpen(bool $hasOpenShift, string $courierId): void
    {
        if (!$hasOpenShift) {
            throw CourierShiftNotOpen::forCourier($courierId);
        }
    }
}
