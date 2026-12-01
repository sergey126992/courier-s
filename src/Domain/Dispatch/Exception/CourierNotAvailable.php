<?php

declare(strict_types=1);

namespace App\Domain\Dispatch\Exception;

use App\Domain\Exception\DomainException;

/**
 * Указанный курьер недоступен: нет смены, профиль неактивен или уже занят (FR-DSP-136).
 */
final class CourierNotAvailable extends DomainException
{
    public static function forCourier(string $courierId, string $reason): self
    {
        return new self(
            \sprintf('Курьер "%s" недоступен: %s.', $courierId, $reason),
            'COURIER_NOT_AVAILABLE',
        );
    }
}
