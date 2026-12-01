<?php

declare(strict_types=1);

namespace App\Domain\Dispatch\Exception;

use App\Domain\Exception\DomainException;

/**
 * Для заказа нет ни одного подходящего курьера (FR-DSP-136).
 */
final class NoCourierAvailable extends DomainException
{
    public static function forOrder(string $orderId): self
    {
        return new self(
            \sprintf('Для заказа "%s" нет доступных курьеров.', $orderId),
            'NO_COURIER_AVAILABLE',
        );
    }
}
