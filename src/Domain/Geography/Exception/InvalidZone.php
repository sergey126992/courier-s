<?php

declare(strict_types=1);

namespace App\Domain\Geography\Exception;

use App\Domain\Exception\DomainException;

/**
 * Зона обслуживания задана некорректно.
 */
final class InvalidZone extends DomainException
{
    public static function forCode(string $code): self
    {
        return new self(
            \sprintf('Код зоны "%s" обязан состоять из латинских букв, цифр, дефиса и подчёркивания: 2–32 символа.', $code),
            'INVALID_ZONE',
        );
    }

    public static function forName(): self
    {
        return new self('Название зоны не может быть пустым.', 'INVALID_ZONE');
    }
}
