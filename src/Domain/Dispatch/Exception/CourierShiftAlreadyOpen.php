<?php

declare(strict_types=1);

namespace App\Domain\Dispatch\Exception;

use App\Domain\Exception\DomainException;

/**
 * У курьера уже есть открытая смена (FR-DSP-102).
 */
final class CourierShiftAlreadyOpen extends DomainException
{
    public static function forCourier(string $courierId): self
    {
        return new self(
            \sprintf('У курьера "%s" уже есть открытая смена.', $courierId),
            'COURIER_SHIFT_ALREADY_OPEN',
        );
    }
}
