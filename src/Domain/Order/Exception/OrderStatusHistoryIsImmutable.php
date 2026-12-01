<?php

declare(strict_types=1);

namespace App\Domain\Order\Exception;

use App\Domain\Exception\DomainException;

/**
 * История статусов доступна только для добавления (FR-ORD-126).
 */
final class OrderStatusHistoryIsImmutable extends DomainException
{
    public static function update(): self
    {
        return new self('Записи истории статусов нельзя изменять.', 'ORDER_STATUS_HISTORY_IS_IMMUTABLE');
    }

    public static function delete(): self
    {
        return new self('Записи истории статусов нельзя удалять.', 'ORDER_STATUS_HISTORY_IS_IMMUTABLE');
    }
}
