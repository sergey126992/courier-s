<?php

declare(strict_types=1);

namespace App\Domain\Geography\Exception;

use App\Domain\Exception\DomainException;

/**
 * Провайдер расстояний недоступен (FR-GEO-126).
 *
 * Ошибка не подменяется нулевым расстоянием: «ноль километров» выглядел бы
 * как корректный результат и испортил бы расчёт стоимости.
 */
final class DistanceProviderUnavailable extends DomainException
{
    public static function because(string $reason): self
    {
        return new self(
            \sprintf('Расстояние сейчас недоступно: %s.', $reason),
            'DISTANCE_PROVIDER_UNAVAILABLE',
        );
    }
}
