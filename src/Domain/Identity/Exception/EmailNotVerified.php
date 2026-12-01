<?php

declare(strict_types=1);

namespace App\Domain\Identity\Exception;

use App\Domain\Exception\DomainException;

/**
 * Действие требует подтверждённого email.
 */
final class EmailNotVerified extends DomainException
{
    public static function create(): self
    {
        return new self('Сначала подтвердите email.', 'EMAIL_NOT_VERIFIED');
    }
}
