<?php

declare(strict_types=1);

namespace App\Domain\Geography\Exception;

use App\Domain\Exception\DomainException;

/**
 * Граница зоны или района задана некорректно.
 */
final class InvalidPolygon extends DomainException
{
    public static function forPointCount(int $count): self
    {
        return new self(
            \sprintf('Граница обязана содержать минимум три вершины, получено %d.', $count),
            'INVALID_POLYGON',
        );
    }

    public static function forPointType(): self
    {
        return new self('Вершина границы обязана быть координатами.', 'INVALID_POLYGON');
    }

    public static function forZeroArea(): self
    {
        return new self('Граница не должна быть вырожденной: её площадь равна нулю.', 'INVALID_POLYGON');
    }

    public static function forStructure(): self
    {
        return new self('Граница не описана как полигон GeoJSON.', 'INVALID_POLYGON');
    }
}
