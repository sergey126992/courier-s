<?php

declare(strict_types=1);

namespace App\Domain\Geography\Contracts;

use App\Domain\Geography\Coordinates;
use App\Domain\Geography\Exception\DistanceProviderUnavailable;

/**
 * Провайдер расстояний между точками (FR-GEO-121).
 *
 * Домен не знает, как считается расстояние: по прямой с коэффициентом,
 * по картам или через внешний сервис. Важен только контракт — ошибка
 * недоступности приходит доменным исключением, а не нулевым значением.
 */
interface DistanceProvider
{
    /**
     * Расстояние между точками в километрах; для совпадающих точек — ноль.
     *
     * @throws DistanceProviderUnavailable провайдер не смог вернуть расстояние
     */
    public function distanceKm(Coordinates $from, Coordinates $to): float;
}
