<?php

declare(strict_types=1);

namespace App\Domain\Identity\Exception;

use App\Domain\Exception\DomainException;

/**
 * Вид лёгкого транспорта указан для другого типа транспорта или отсутствует.
 */
final class InvalidTransportKind extends DomainException
{
    public static function forType(string $type): self
    {
        return new self(\sprintf('Вид лёгкого транспорта не применим к "%s".', $type), 'INVALID_TRANSPORT_KIND');
    }

    public static function missing(): self
    {
        return new self('Для лёгкого транспорта нужно указать вид.', 'INVALID_TRANSPORT_KIND');
    }
}
