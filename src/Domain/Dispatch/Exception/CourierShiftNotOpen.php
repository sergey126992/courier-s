<?php

declare(strict_types=1);

namespace App\Domain\Dispatch\Exception;

use App\Domain\Exception\DomainException;

/**
 * Смена не открыта: закрывать нечего (FR-DSP-104).
 */
final class CourierShiftNotOpen extends DomainException
{
    public static function forShift(string $shiftId): self
    {
        return new self(\sprintf('Смена "%s" не открыта.', $shiftId), 'COURIER_SHIFT_NOT_OPEN');
    }

    public static function forCourier(string $courierId): self
    {
        return new self(\sprintf('У курьера "%s" нет открытой смены.', $courierId), 'COURIER_SHIFT_NOT_OPEN');
    }
}
