<?php

declare(strict_types=1);

namespace App\Domain\Order\Exception;

use App\Domain\Exception\DomainException;

/**
 * Зафиксированная цена не соответствует транспорту заказа (FR-ORD-103).
 *
 * Заказ хранит результат расчёта как есть: цена, посчитанная не для этого
 * транспорта, — дефект данных, а не повод пересчитать заказ.
 */
final class OrderPriceMismatch extends DomainException
{
    public static function forTransport(string $transport, string $quoteTransport): self
    {
        return new self(
            \sprintf('Цена рассчитана для транспорта «%s», а заказ оформлен на «%s».', $quoteTransport, $transport),
            'ORDER_PRICE_MISMATCH',
        );
    }
}
