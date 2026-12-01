<?php

declare(strict_types=1);

namespace App\Domain\Geography;

use App\Domain\Geography\Exception\InvalidPolygon;

/**
 * Замкнутая граница района или зоны обслуживания.
 *
 * Хранится как список вершин без повтора первой точки: замыкание —
 * подробность формата, а не смысла. Проверка попадания точки выполняется
 * здесь же, чистым PHP: домен не знает ни картографии, ни базы.
 */
final readonly class Polygon
{
    /**
     * Средний радиус Земли в километрах: нужен только для площади.
     */
    private const float EARTH_RADIUS_KM = 6371.0088;

    /**
     * Допуск сравнения площадей: площади равны, если различаются меньше чем на эту величину.
     */
    private const float AREA_EPSILON = 1e-9;

    /**
     * @var list<Coordinates>
     */
    private array $points;

    /**
     * @param array<array-key, mixed> $points вершины в порядке обхода, минимум три
     *
     * @throws InvalidPolygon вершин меньше трёх, граница вырождена или вершина не координаты
     */
    public function __construct(array $points)
    {
        if (\count($points) < 3) {
            throw InvalidPolygon::forPointCount(\count($points));
        }

        $vertices = [];

        foreach ($points as $point) {
            if (!$point instanceof Coordinates) {
                throw InvalidPolygon::forPointType();
            }

            $vertices[] = $point;
        }

        $this->points = $vertices;

        if ($this->areaSquareKm() <= self::AREA_EPSILON) {
            throw InvalidPolygon::forZeroArea();
        }
    }

    /**
     * Восстанавливает полигон из GeoJSON-подобной структуры хранения.
     *
     * @param array<string, mixed> $payload
     *
     * @throws InvalidPolygon структура не описывает полигон
     */
    public static function fromGeoJson(array $payload): self
    {
        $coordinates = $payload['coordinates'] ?? null;

        if (!\is_array($coordinates) || !isset($coordinates[0]) || !\is_array($coordinates[0])) {
            throw InvalidPolygon::forStructure();
        }

        $pairs = array_values(array_filter($coordinates[0], static fn (mixed $pair): bool => \is_array($pair)));
        $points = [];

        foreach ($pairs as $pair) {
            $latitude = $pair[1] ?? null;
            $longitude = $pair[0] ?? null;

            if (!is_numeric($latitude) || !is_numeric($longitude)) {
                throw InvalidPolygon::forStructure();
            }

            $points[] = new Coordinates((float) $latitude, (float) $longitude);
        }

        // Кольцо GeoJSON замкнуто: последняя точка повторяет первую, в домене повтор не нужен.
        $lastIndex = \count($points) - 1;

        if ($lastIndex > 0 && $points[0]->equals($points[$lastIndex])) {
            array_pop($points);
        }

        return new self($points);
    }

    /**
     * Представление для хранения: GeoJSON-полигон с замкнутым кольцом.
     *
     * @return array{type: string, coordinates: list<list<array{0: float, 1: float}>>}
     */
    public function toGeoJson(): array
    {
        $ring = [];

        foreach ($this->points as $point) {
            // GeoJSON хранит координаты в порядке «долгота, широта».
            $ring[] = [$point->longitude(), $point->latitude()];
        }

        // Замыкание кольца: полигон не может быть пустым по построению.
        $ring[] = $ring[0];

        return ['type' => 'Polygon', 'coordinates' => [$ring]];
    }

    /**
     * Вершины границы в порядке обхода.
     *
     * @return list<Coordinates>
     */
    public function points(): array
    {
        return $this->points;
    }

    /**
     * Лежит ли точка внутри границы или на ней.
     *
     * Алгоритм лучей: точка на ребре считается принадлежащей границе,
     * иначе пограничные адреса выпадали бы из зоны случайным образом.
     */
    public function contains(Coordinates $point): bool
    {
        $inside = false;
        $count = \count($this->points);

        for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
            $a = $this->points[$i];
            $b = $this->points[$j];

            if ($this->isOnSegment($point, $a, $b)) {
                return true;
            }

            $intersects = ($a->latitude() > $point->latitude()) !== ($b->latitude() > $point->latitude());

            if (!$intersects) {
                continue;
            }

            $crossLongitude = ($b->longitude() - $a->longitude())
                * ($point->latitude() - $a->latitude())
                / ($b->latitude() - $a->latitude())
                + $a->longitude();

            if ($point->longitude() < $crossLongitude) {
                $inside = !$inside;
            }
        }

        return $inside;
    }

    /**
     * Площадь в квадратных километрах.
     *
     * Вершины проецируются на плоскость вокруг средней широты: для города
     * этого достаточно, а сравнение площадей остаётся детерминированным.
     */
    public function areaSquareKm(): float
    {
        $meanLatitude = 0.0;

        foreach ($this->points as $point) {
            $meanLatitude += $point->latitude();
        }

        $meanLatitude /= \count($this->points);
        $latitudeScale = \deg2rad(1.0) * self::EARTH_RADIUS_KM;
        $longitudeScale = $latitudeScale * cos(\deg2rad($meanLatitude));

        $sum = 0.0;
        $count = \count($this->points);

        for ($i = 0; $i < $count; ++$i) {
            $current = $this->points[$i];
            $next = $this->points[($i + 1) % $count];

            $x1 = $current->longitude() * $longitudeScale;
            $y1 = $current->latitude() * $latitudeScale;
            $x2 = $next->longitude() * $longitudeScale;
            $y2 = $next->latitude() * $latitudeScale;

            $sum += $x1 * $y2 - $x2 * $y1;
        }

        return abs($sum) / 2.0;
    }

    /**
     * Точка лежит на отрезке границы.
     */
    private function isOnSegment(Coordinates $point, Coordinates $a, Coordinates $b): bool
    {
        $cross = ($b->longitude() - $a->longitude()) * ($point->latitude() - $a->latitude())
            - ($b->latitude() - $a->latitude()) * ($point->longitude() - $a->longitude());

        if (abs($cross) > 1e-12) {
            return false;
        }

        $withinLatitude = $point->latitude() >= min($a->latitude(), $b->latitude()) - 1e-12
            && $point->latitude() <= max($a->latitude(), $b->latitude()) + 1e-12;
        $withinLongitude = $point->longitude() >= min($a->longitude(), $b->longitude()) - 1e-12
            && $point->longitude() <= max($a->longitude(), $b->longitude()) + 1e-12;

        return $withinLatitude && $withinLongitude;
    }
}
