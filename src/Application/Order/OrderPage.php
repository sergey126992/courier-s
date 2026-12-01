<?php

declare(strict_types=1);

namespace App\Application\Order;

/**
 * Страница списка заказов с курсорами соседних страниц (FR-ORD-132).
 */
final readonly class OrderPage
{
    /**
     * @param list<OrderListItem> $items
     */
    public function __construct(
        public array $items,
        public int $perPage,
        public bool $hasMore,
        public ?OrderCursor $next,
        public ?OrderCursor $prev,
    ) {
    }
}
