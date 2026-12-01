<?php

declare(strict_types=1);

namespace App\Domain\Dispatch\Exception;

use App\Domain\Exception\DomainException;

/**
 * У пользователя нет профиля курьера (FR-DSP-105): действие недоступно.
 */
final class CourierProfileMissing extends DomainException
{
    public static function create(): self
    {
        return new self('Профиль курьера не настроен.', 'FORBIDDEN');
    }
}
