<?php

declare(strict_types=1);

namespace App\Application\Dispatch;

use App\Domain\Dispatch\AssignmentStatus;
use App\Domain\Order\OrderStatus;

/**
 * Строка списка назначений курьера.
 */
final readonly class AssignmentListItem
{
    public function __construct(
        public string $id,
        public string $orderId,
        public string $orderNumber,
        public AssignmentStatus $status,
        public OrderStatus $orderStatus,
        public string $strategy,
        public ?float $distanceToPickupKm,
        public \DateTimeImmutable $assignedAt,
    ) {
    }
}
