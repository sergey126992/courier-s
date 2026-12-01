<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Response\Order;

use App\Application\Order\OrderListItem;
use App\Application\Order\OrderPage;
use App\Domain\Order\Order;
use App\Domain\Pricing\BreakdownLine;

/**
 * Представление заказов в API (ЧТЗ 8.2 и 8.3).
 *
 * Доменные объекты наружу не отдаются: суммы — целые минорные единицы,
 * строки разбивки — без объектов денег, время — с офсетом.
 */
final class OrderResponse
{
    private function __construct()
    {
    }

    /**
     * Полная форма созданного заказа.
     *
     * @return array<string, mixed>
     */
    public static function created(Order $order): array
    {
        return [
            'data' => [
                'id' => $order->id(),
                'number' => $order->number()->value(),
                'tracking_code' => $order->trackingCode()->value(),
                'status' => $order->status()->value,
                'transport' => $order->transport()->value,
                'light_vehicle_kind' => $order->lightTransportKind()?->value,
                'distance_km' => $order->quote()->distance()->kilometers(),
                'eta_minutes' => $order->quote()->etaMinutes(),
                'price' => [
                    'amount' => $order->quote()->total()->amount(),
                    'currency' => $order->quote()->total()->currency(),
                ],
                'breakdown' => array_map(
                    static fn (BreakdownLine $line): array => [
                        'code' => $line->code()->value,
                        'label' => $line->label(),
                        'amount' => $line->amount()->amount(),
                    ],
                    $order->quote()->lines(),
                ),
                'pickup' => [
                    'district' => $order->pickupAddress()->district(),
                    'street' => $order->pickupAddress()->street(),
                    'house' => $order->pickupAddress()->house(),
                ],
                'dropoff' => [
                    'district' => $order->dropoffAddress()->district(),
                    'street' => $order->dropoffAddress()->street(),
                    'house' => $order->dropoffAddress()->house(),
                ],
                'created_at' => $order->createdAt()->format(\DATE_ATOM),
            ],
        ];
    }

    /**
     * Состояние заказа после отмены.
     *
     * @return array<string, mixed>
     */
    public static function cancelled(Order $order): array
    {
        return [
            'data' => [
                'id' => $order->id(),
                'number' => $order->number()->value(),
                'status' => $order->status()->value,
                'cancelled_at' => $order->cancelledAt()?->format(\DATE_ATOM),
            ],
        ];
    }

    /**
     * Страница списка заказов с готовыми ссылками.
     *
     * @param array{next: string|null, prev: string|null} $links
     *
     * @return array<string, mixed>
     */
    public static function page(OrderPage $page, array $links): array
    {
        return [
            'data' => array_map(self::listItem(...), $page->items),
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
    private static function listItem(OrderListItem $item): array
    {
        return [
            'id' => $item->id,
            'number' => $item->number,
            'tracking_code' => $item->trackingCode,
            'status' => $item->status->value,
            'transport' => $item->transport,
            'light_vehicle_kind' => $item->lightTransportKind,
            'distance_km' => $item->distanceKm,
            'eta_minutes' => $item->etaMinutes,
            'price' => [
                'amount' => $item->priceAmount,
                'currency' => $item->priceCurrency,
            ],
            'created_at' => $item->createdAt->format(\DATE_ATOM),
        ];
    }
}
