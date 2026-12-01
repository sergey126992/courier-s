<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Response\Dispatch;

use App\Application\Dispatch\AssignmentListItem;
use App\Application\Dispatch\AssignmentPage;

/**
 * Список назначений курьера: активное первым, затем история (FR-DSP-146).
 */
final class AssignmentListResponse
{
    private function __construct()
    {
    }

    /**
     * @param array{next: string|null, prev: string|null} $links
     *
     * @return array<string, mixed>
     */
    public static function page(AssignmentPage $page, array $links): array
    {
        return [
            'data' => array_map(self::item(...), [...$page->active, ...$page->items]),
            'pagination' => [
                'per_page' => $page->perPage,
                'has_more' => $page->hasMore,
                'next' => $links['next'],
                'prev' => $links['prev'],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function item(AssignmentListItem $item): array
    {
        return [
            'id' => $item->id,
            'order_id' => $item->orderId,
            'order_number' => $item->orderNumber,
            'status' => $item->status->value,
            'order_status' => $item->orderStatus->value,
            'strategy' => $item->strategy,
            'distance_to_pickup_km' => $item->distanceToPickupKm,
            'assigned_at' => $item->assignedAt->format(\DATE_ATOM),
        ];
    }
}
