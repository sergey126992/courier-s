<?php

declare(strict_types=1);

namespace App\Tests\Support\Geography;

use App\Domain\Geography\Contracts\DistanceProvider;
use App\Domain\Geography\Coordinates;
use App\Domain\Geography\Exception\DistanceProviderUnavailable;

/**
 * Провайдер-заглушка: считает обращения и умеет «падать».
 *
 * Нужен, чтобы проверить кэш-декоратор: второй одинаковый запрос не должен
 * доходить до провайдера, а недоступность обязана проходить наружу как есть.
 */
final class CountingDistanceProvider implements DistanceProvider
{
    private int $calls = 0;

    /**
     * @param float|null $value расстояние, которое вернёт провайдер
     */
    public function __construct(
        private ?float $value = 1.5,
    ) {
    }

    public function distanceKm(Coordinates $from, Coordinates $to): float
    {
        ++$this->calls;

        if (null === $this->value) {
            throw DistanceProviderUnavailable::because('заглушка недоступна');
        }

        return $this->value;
    }

    public function calls(): int
    {
        return $this->calls;
    }
}
