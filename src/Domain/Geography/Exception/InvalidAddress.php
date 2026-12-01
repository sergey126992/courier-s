<?php

declare(strict_types=1);

namespace App\Domain\Geography\Exception;

use App\Domain\Exception\DomainException;

/**
 * Некорректный адрес.
 */
final class InvalidAddress extends DomainException
{
    public static function forField(string $field): self
    {
        return new self(
            \sprintf('Поле адреса «%s» обязательно и не может быть пустым.', $field),
            'INVALID_ADDRESS',
        );
    }
}
