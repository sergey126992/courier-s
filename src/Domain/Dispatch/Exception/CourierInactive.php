<?php

declare(strict_types=1);

namespace App\Domain\Dispatch\Exception;

use App\Domain\Exception\DomainException;

/**
 * Профиль курьера деактивирован (FR-DSP-105).
 */
final class CourierInactive extends DomainException
{
    public static function forCourier(string $courierId): self
    {
        return new self(
            \sprintf('Курьер "%s" деактивирован и не может работать.', $courierId),
            'COURIER_INACTIVE',
        );
    }
}
