<?php

declare(strict_types=1);

namespace App\Domain\Geography\Exception;

use App\Domain\Exception\DomainException;

/**
 * Район обслуживания задан некорректно.
 */
final class InvalidServiceArea extends DomainException
{
    public static function forDistrict(): self
    {
        return new self('Название района не может быть пустым.', 'INVALID_SERVICE_AREA');
    }

    public static function forZoneCode(): self
    {
        return new self('Район обязан ссылаться на зону обслуживания.', 'INVALID_SERVICE_AREA');
    }
}
