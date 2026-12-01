<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Response\Dispatch;

use App\Domain\Dispatch\Assignment;
use App\Domain\Order\OrderStatus;

/**
 * Результат назначения курьера (ЧТЗ 8.2).
 */
final class AssignmentResponse
{
    private function __construct()
    {
    }

    /**
     * @return array<string, mixed>
     */
    public static function created(Assignment $assignment, OrderStatus $orderStatus): array
    {
        return [
            'data' => [
                'id' => $assignment->id(),
                'order_id' => $assignment->orderId(),
                'courier_id' => $assignment->courierId(),
                'status' => $assignment->status()->value,
                'strategy' => $assignment->strategy(),
                'distance_to_pickup_km' => $assignment->distanceToPickupKm(),
                'assigned_at' => $assignment->assignedAt()->format(\DATE_ATOM),
                'order_status' => $orderStatus->value,
            ],
        ];
    }
}
