<?php

declare(strict_types=1);

namespace App\Domain\Identity\Exception;

use App\Domain\Exception\DomainException;

/**
 * Пользователь с таким идентификатором не найден.
 */
final class UserNotFound extends DomainException
{
    public static function withId(string $id): self
    {
        return new self(\sprintf('Пользователь "%s" не найден.', $id), 'USER_NOT_FOUND');
    }
}
