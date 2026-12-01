<?php

declare(strict_types=1);

namespace App\Domain\Identity\Exception;

use App\Domain\Exception\DomainException;

/**
 * Подпись ссылки неверна или срок её действия истёк.
 */
final class InvalidSignature extends DomainException
{
    public static function create(): self
    {
        return new self('Ссылка недействительна или устарела.', 'INVALID_SIGNATURE');
    }
}
