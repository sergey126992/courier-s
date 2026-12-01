<?php

declare(strict_types=1);

namespace App\Domain\Identity\Exception;

use App\Domain\Exception\DomainException;

/**
 * Неверная пара email/пароль. Причина не раскрывается: ответ не должен
 * подсказывать, существует ли такой пользователь.
 */
final class InvalidCredentials extends DomainException
{
    public static function create(): self
    {
        return new self('Неверный email или пароль.', 'INVALID_CREDENTIALS');
    }
}
