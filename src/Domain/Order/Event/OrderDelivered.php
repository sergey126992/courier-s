<?php

declare(strict_types=1);

namespace App\Domain\Order\Event;

/**
 * Доменное событие: заказ вручён (`order.delivered`).
 */
final readonly class OrderDelivered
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
