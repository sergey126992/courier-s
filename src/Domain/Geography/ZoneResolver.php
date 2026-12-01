<?php

declare(strict_types=1);

namespace App\Domain\Geography;

use App\Domain\Geography\Exception\AddressOutsideServiceArea;

/**
 * Определение зоны по координатам (FR-GEO-113, FR-GEO-117).
 *
 * Правило выбора не зависит от порядка записей в базе: среди зон, накрывающих
 * точку, выигрывает зона меньшей площади (более точная), при равенстве
 * площадей — зона с меньшим кодом. Деактивированные зоны не участвуют
 * в проверке новых заказов (FR-GEO-106).
 */
final readonly class ZoneResolver
{
    /**
     * Допуск сравнения площадей: при такой разнице площади считаются равными.
     */
    private const float AREA_EPSILON = 1e-9;

    /**
     * @param iterable<Zone> $zones все известные зоны
     *
     * @throws AddressOutsideServiceArea точка не попадает ни в одну активную зону
     */
    public function resolve(Coordinates $point, iterable $zones): Zone
    {
        $candidates = [];

        foreach ($zones as $zone) {
            if (!$zone->isActive() || !$zone->contains($point)) {
                continue;
            }

            $candidates[] = $zone;
        }

        if ([] === $candidates) {
            throw AddressOutsideServiceArea::forCoordinates($point);
        }

        usort($candidates, self::compare(...));

        return $candidates[0];
    }

    /**
     * Меньшая площадь выигрывает; при равной площади — меньший код.
     */
    private static function compare(Zone $left, Zone $right): int
    {
        $areaDiff = $left->areaSquareKm() - $right->areaSquareKm();

        if (abs($areaDiff) > self::AREA_EPSILON) {
            return $areaDiff <=> 0.0;
        }

        return strcmp($left->code(), $right->code());
    }
}
