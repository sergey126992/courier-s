<?php

declare(strict_types=1);

namespace App\Domain\Dispatch\Event;

/**
 * Доменное событие: курьер закрыл смену (`courier.shift.ended`).
 */
final readonly class ShiftEnded
{
    public function __construct(
        public string $shiftId,
        public string $courierId,
        public \DateTimeImmutable $startedAt,
        public \DateTimeImmutable $endedAt,
    ) {
    }
}
