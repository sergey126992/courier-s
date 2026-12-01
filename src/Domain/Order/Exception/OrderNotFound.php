<?php

declare(strict_types=1);

namespace App\Domain\Order\Exception;

use App\Domain\Exception\DomainException;

/**
 * Заказ не найден. Чужой и несуществующий заказы неотличимы (FR-ORD-135).
 */
final class OrderNotFound extends DomainException
{
    public static function withId(string $id): self
    {
        return new self(\sprintf('Заказ "%s" не найден.', $id), 'ORDER_NOT_FOUND');
    }
}
