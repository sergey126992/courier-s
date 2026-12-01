<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Mapper\Geography;

use App\Domain\Geography\Polygon;

/**
 * Граница между доменным полигоном и форматом хранения (GeoJSON в `jsonb`).
 *
 * Маппинг собран в одном месте: и запись зоны, и запись района, и восстановление
 * из базы проходят через него, поэтому формат не расходится между таблицами.
 */
final class PolygonMapper
{
    /**
     * @return array<string, mixed>
     */
    public static function toStorage(Polygon $polygon): array
    {
        return $polygon->toGeoJson();
    }

    /**
     * @param array<string, mixed> $stored
     */
    public static function toDomain(array $stored): Polygon
    {
        return Polygon::fromGeoJson($stored);
    }
}
