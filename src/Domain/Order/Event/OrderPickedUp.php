<?php

declare(strict_types=1);

namespace App\Domain\Order\Event;

/**
 * Доменное событие: курьер забрал посылку (`order.picked_up`).
 */
final readonly class OrderPickedUp
{
    public function __construct(
        public string $orderId,
        public string $trackingCode,
        public string $senderId,
        public string $assignmentId,
        public string $courierId,
        public \DateTimeImmutable $occurredAt,
    ) {
    }
}
