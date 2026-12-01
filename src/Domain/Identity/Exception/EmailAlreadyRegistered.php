<?php

declare(strict_types=1);

namespace App\Domain\Identity\Exception;

use App\Domain\Exception\DomainException;

/**
 * Email уже занят другим пользователем.
 */
final class EmailAlreadyRegistered extends DomainException
{
    public static function becauseEmailExists(string $email): self
    {
        return new self(\sprintf('Пользователь с email "%s" уже зарегистрирован.', $email), 'EMAIL_ALREADY_REGISTERED');
    }
}
