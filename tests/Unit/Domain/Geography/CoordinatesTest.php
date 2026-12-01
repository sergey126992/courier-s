<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Geography;

use App\Domain\Geography\Coordinates;
use App\Domain\Geography\Exception\InvalidCoordinates;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Координаты: диапазоны и точность.
 */
final class CoordinatesTest extends TestCase
{
    #[Test]
    public function itKeepsValidCoordinates(): void
    {
        $coordinates = new Coordinates(55.755826, 37.6173);

        self::assertSame(55.755826, $coordinates->latitude());
        self::assertSame(37.6173, $coordinates->longitude());
        self::assertSame(['latitude' => 55.755826, 'longitude' => 37.6173], $coordinates->toArray());
    }

    #[Test]
    public function itComparesByValue(): void
    {
        self::assertTrue((new Coordinates(55.75, 37.61))->equals(new Coordinates(55.75, 37.61)));
        self::assertFalse((new Coordinates(55.75, 37.61))->equals(new Coordinates(55.76, 37.61)));
    }

    #[Test]
    public function itRejectsOutOfRangeValues(): void
    {
        $this->expectException(InvalidCoordinates::class);
        new Coordinates(90.5, 37.6);
    }

    #[Test]
    public function itRejectsLongitudeOutOfRange(): void
    {
        $this->expectException(InvalidCoordinates::class);
        new Coordinates(55.7, 180.5);
    }

    #[Test]
    public function itRejectsTooPreciseValues(): void
    {
        $this->expectException(InvalidCoordinates::class);
        new Coordinates(55.1234567, 37.6);
    }
}
