<?php

declare(strict_types=1);

namespace App\Factory\Geography;

use App\Domain\Geography\Coordinates;
use App\Domain\Geography\Polygon;

/**
 * Геометрия демонстрационных зон: прямоугольник вокруг точки.
 *
 * Фигуры строятся доменным полигоном, поэтому демо-данные не могут нарушить
 * правила границ: вырожденный или незамкнутый прямоугольник просто не создастся.
 */
final class DemoGeometry
{
    /**
     * @return array<string, mixed> граница в формате GeoJSON
     */
    public static function square(float $latitude, float $longitude, float $latitudeDelta, float $longitudeDelta): array
    {
        $polygon = new Polygon([
            new Coordinates(self::coordinate($latitude - $latitudeDelta), self::coordinate($longitude - $longitudeDelta)),
            new Coordinates(self::coordinate($latitude - $latitudeDelta), self::coordinate($longitude + $longitudeDelta)),
            new Coordinates(self::coordinate($latitude + $latitudeDelta), self::coordinate($longitude + $longitudeDelta)),
            new Coordinates(self::coordinate($latitude + $latitudeDelta), self::coordinate($longitude - $longitudeDelta)),
        ]);

        return $polygon->toGeoJson();
    }

    /**
     * Округление до точности координат (шесть знаков): без него сумма
     * дробных приращений даёт значения вида 55.849999999999994.
     */
    private static function coordinate(float $value): float
    {
        return round($value, 6);
    }
}
