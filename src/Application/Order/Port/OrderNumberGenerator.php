<?php

declare(strict_types=1);

namespace App\Application\Order\Port;

use App\Domain\Order\OrderNumber;

/**
 * Выдача человекочитаемого номера заказа (FR-ORD-105).
 *
 * Номер выдаёт последовательность базы, а не приложение: параллельные запросы
 * не могут получить одинаковый номер.
 */
interface OrderNumberGenerator
{
    public function next(): OrderNumber;
}
