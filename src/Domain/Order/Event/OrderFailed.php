<?php

declare(strict_types=1);

namespace App\Domain\Order\Event;

/**
 * Доменное событие: попытка доставки неудачна (`order.failed`).
 */
final readonly class OrderFailed
{
    public function __construct(
        public string $orderId,
        public string $trackingCode,
        public string $senderId,
        public string $assignmentId,
        public string $courierId,
        public string $reason,
        public \DateTimeImmutable $occurredAt,
    ) {
    }
}
