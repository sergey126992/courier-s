<?php

declare(strict_types=1);

namespace App\Domain\Dispatch\Event;

/**
 * Доменное событие: курьер открыл смену (`courier.shift.started`).
 */
final readonly class ShiftStarted
{
    public function __construct(
        public string $shiftId,
        public string $courierId,
        public ?string $zoneCode,
        public \DateTimeImmutable $startedAt,
    ) {
    }
}
