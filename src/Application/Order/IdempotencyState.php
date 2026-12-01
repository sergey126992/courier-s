<?php

declare(strict_types=1);

namespace App\Application\Order;

/**
 * Состояние запроса с ключом идемпотентности.
 *
 * `InProgress` — запрос ещё выполняется: повторный такой же запрос получает
 * конфликт состояния, а не второй заказ (FR-ORD-110).
 */
enum IdempotencyState: string
{
    case InProgress = 'in_progress';
    case Completed = 'completed';
}
