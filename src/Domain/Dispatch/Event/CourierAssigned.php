<?php

declare(strict_types=1);

namespace App\Domain\Dispatch\Event;

/**
 * Доменное событие: курьер назначен на заказ.
 */
final readonly class CourierAssigned
{
    public function __construct(
        public string $assignmentId,
        public string $orderId,
        public string $trackingCode,
        public string $senderId,
        public string $courierId,
        public string $strategy,
        public \DateTimeImmutable $assignedAt,
    ) {
    }
}
