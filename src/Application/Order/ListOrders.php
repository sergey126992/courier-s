<?php

declare(strict_types=1);

namespace App\Application\Order;

use App\Application\Order\Port\OrderListReader;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Список заказов с фильтрами и keyset-пагинацией (FR-ORD-131…133).
 *
 * Размер страницы ограничивается конфигурацией: клиент не может запросить
 * больше максимума, а по умолчанию получает значение из настроек.
 */
final readonly class ListOrders
{
    public function __construct(
        private OrderListReader $reader,
        #[Autowire('%courier.orders.list.default_limit%')]
        private int $defaultLimit,
        #[Autowire('%courier.orders.list.max_limit%')]
        private int $maxLimit,
    ) {
    }

    public function __invoke(ListOrdersQuery $query): OrderPage
    {
        $limit = $query->limit > 0 ? min($query->limit, $this->maxLimit) : $this->defaultLimit;

        return $this->reader->read(new ListOrdersQuery(
            $query->senderId,
            $query->statuses,
            $query->from,
            $query->to,
            $query->cursor,
            $limit,
            $query->backward,
        ));
    }
}
