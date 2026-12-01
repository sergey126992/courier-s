<?php

declare(strict_types=1);

namespace App\Application\Order\Port;

use App\Application\Order\ListOrdersQuery;
use App\Application\Order\OrderPage;

/**
 * Порт чтения списка заказов.
 *
 * Реализация обязана возвращать страницу одним запросом с курсором:
 * смещение (`OFFSET`) не используется, чтобы глубокие страницы не деградировали.
 */
interface OrderListReader
{
    public function read(ListOrdersQuery $query): OrderPage;
}
