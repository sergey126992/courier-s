<?php

declare(strict_types=1);

namespace App\Domain\Pricing\Exception;

use App\Domain\Exception\DomainException;

/**
 * Некорректное расстояние маршрута.
 */
final class InvalidDistance extends DomainException
{
    public static function forKilometers(float $kilometers): self
    {
        return new self(
            \sprintf(
                'Расстояние обязано быть неотрицательным с точностью до 0.01 км, получено %s км.',
                $kilometers,
            ),
            'INVALID_DISTANCE',
        );
    }
}
