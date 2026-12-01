<?php

declare(strict_types=1);

namespace App\Domain\Tracking\Exception;

use App\Domain\Exception\DomainException;

/**
 * Попытка изменить или удалить геоточку (FR-TRK-102).
 *
 * Это дефект кода, а не действие клиента: лента геоточек только дополняется,
 * а на уровне схемы запрет держит триггер.
 */
final class TrackingPointsAreImmutable extends DomainException
{
    public static function updateBlocked(string $id): self
    {
        return new self(\sprintf('Геоточку "%s" нельзя изменить: лента только дополняется.', $id), 'TRACKING_POINTS_ARE_IMMUTABLE');
    }

    public static function deleteBlocked(string $id): self
    {
        return new self(\sprintf('Геоточку "%s" нельзя удалить: лента только дополняется.', $id), 'TRACKING_POINTS_ARE_IMMUTABLE');
    }
}
