<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Geography;

use App\Domain\Geography\Coordinates;
use App\Domain\Geography\Exception\InvalidPolygon;
use App\Domain\Geography\Polygon;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Граница района: попадание точки, площадь и перенос в формат хранения.
 */
final class PolygonTest extends TestCase
{
    #[Test]
    public function itContainsPointInsideAndOnBoundary(): void
    {
        $polygon = self::square();

        self::assertTrue($polygon->contains(new Coordinates(55.7500, 37.6200)), 'Внутри границы.');
        self::assertTrue($polygon->contains(new Coordinates(55.7400, 37.6000)), 'На границе: угол.');
        self::assertTrue($polygon->contains(new Coordinates(55.7500, 37.6000)), 'На границе: ребро.');
    }

    #[Test]
    public function itDoesNotContainPointsOutside(): void
    {
        $polygon = self::square();

        self::assertFalse($polygon->contains(new Coordinates(55.9000, 37.6200)));
        self::assertFalse($polygon->contains(new Coordinates(55.7500, 37.9000)));
    }

    #[Test]
    public function itComputesAreaInSquareKilometers(): void
    {
        // Прямоугольник 0.02° по широте и 0.04° по долготе на широте 55.75:
        // примерно 2.22 км на 2.50 км.
        self::assertEqualsWithDelta(5.56, self::square()->areaSquareKm(), 0.05);
    }

    #[Test]
    public function itRoundTripsThroughGeoJson(): void
    {
        $polygon = self::square();

        $restored = Polygon::fromGeoJson($polygon->toGeoJson());

        self::assertSame(
            array_map(static fn (Coordinates $point): array => $point->toArray(), $polygon->points()),
            array_map(static fn (Coordinates $point): array => $point->toArray(), $restored->points()),
        );
        self::assertEqualsWithDelta($polygon->areaSquareKm(), $restored->areaSquareKm(), 1e-9);
    }

    #[Test]
    public function itRejectsLessThanThreePoints(): void
    {
        $this->expectException(InvalidPolygon::class);
        $this->expectExceptionMessage('минимум три вершины');

        new Polygon([new Coordinates(55.75, 37.62), new Coordinates(55.76, 37.63)]);
    }

    #[Test]
    public function itRejectsDegenerateBoundary(): void
    {
        $this->expectException(InvalidPolygon::class);

        new Polygon([
            new Coordinates(55.75, 37.62),
            new Coordinates(55.76, 37.63),
            new Coordinates(55.77, 37.64),
        ]);
    }

    #[Test]
    public function itRejectsBrokenGeoJson(): void
    {
        $this->expectException(InvalidPolygon::class);

        Polygon::fromGeoJson(['type' => 'Polygon']);
    }

    /**
     * Квадрат вокруг центра Москвы: 55.74–55.76 широты, 37.60–37.64 долготы.
     */
    private static function square(): Polygon
    {
        return new Polygon([
            new Coordinates(55.7400, 37.6000),
            new Coordinates(55.7400, 37.6400),
            new Coordinates(55.7600, 37.6400),
            new Coordinates(55.7600, 37.6000),
        ]);
    }
}
