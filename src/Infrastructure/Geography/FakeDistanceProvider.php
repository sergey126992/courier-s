<?php

declare(strict_types=1);

namespace App\Infrastructure\Geography;

use App\Domain\Geography\Contracts\DistanceProvider;
use App\Domain\Geography\Coordinates;

/**
 * Локальный провайдер расстояний (FR-GEO-122).
 *
 * Считает расстояние по прямой между координатами и умножает его на
 * коэффициент удлинения маршрута из конфигурации: результат детерминирован,
 * сеть не используется, а коэффициент можно менять без правки кода.
 */
final readonly class FakeDistanceProvider implements DistanceProvider
{
    /**
     * Средний радиус Земли в километрах.
     */
    private const float EARTH_RADIUS_KM = 6371.0088;

    /**
     * Точность результата в километрах: три знака — это метры.
     */
    private const int RESULT_DECIMALS = 3;

    /**
     * @throws \InvalidArgumentException коэффициент удлинения меньше единицы
     */
    public function __construct(
        private float $detourFactor,
    ) {
        if ($this->detourFactor < 1.0) {
            throw new \InvalidArgumentException('Коэффициент удлинения маршрута не может быть меньше единицы.');
        }
    }

    public function distanceKm(Coordinates $from, Coordinates $to): float
    {
        $straightKm = self::straightDistanceKm($from, $to);

        if (0.0 === $straightKm) {
            return 0.0;
        }

        return round($straightKm * $this->detourFactor, self::RESULT_DECIMALS);
    }

    /**
     * Расстояние по дуге большого круга между двумя точками.
     */
    private static function straightDistanceKm(Coordinates $from, Coordinates $to): float
    {
        $latitudeDelta = deg2rad($to->latitude() - $from->latitude());
        $longitudeDelta = deg2rad($to->longitude() - $from->longitude());

        $a = sin($latitudeDelta / 2) ** 2
            + cos(deg2rad($from->latitude())) * cos(deg2rad($to->latitude())) * sin($longitudeDelta / 2) ** 2;

        return 2 * self::EARTH_RADIUS_KM * asin(min(1.0, sqrt($a)));
    }
}
