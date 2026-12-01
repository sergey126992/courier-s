<?php

declare(strict_types=1);

namespace App\Tests\Unit\Geography;

use App\Domain\Geography\Coordinates;
use App\Infrastructure\Geography\FakeDistanceProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Локальный провайдер расстояний: детерминированный расчёт без сети.
 */
final class FakeDistanceProviderTest extends TestCase
{
    private const float CENTER_LATITUDE = 55.7558;

    private const float CENTER_LONGITUDE = 37.6173;

    #[Test]
    public function itMultipliesStraightDistanceByDetourFactor(): void
    {
        $from = new Coordinates(self::CENTER_LATITUDE, self::CENTER_LONGITUDE);
        $to = new Coordinates(55.8000, 37.6000);

        $straight = new FakeDistanceProvider(1.0);
        $detoured = new FakeDistanceProvider(1.25);

        self::assertEqualsWithDelta(
            $straight->distanceKm($from, $to) * 1.25,
            $detoured->distanceKm($from, $to),
            0.002,
        );
    }

    #[Test]
    public function itIsDeterministicAndSymmetric(): void
    {
        $provider = new FakeDistanceProvider(1.25);
        $from = new Coordinates(55.7558, 37.6173);
        $to = new Coordinates(55.8000, 37.6000);

        self::assertSame($provider->distanceKm($from, $to), $provider->distanceKm($from, $to));
        self::assertSame($provider->distanceKm($from, $to), $provider->distanceKm($to, $from));
    }

    #[Test]
    public function itReturnsZeroForTheSamePoint(): void
    {
        $provider = new FakeDistanceProvider(1.25);
        $point = new Coordinates(55.7558, 37.6173);

        self::assertSame(0.0, $provider->distanceKm($point, $point));
    }

    #[Test]
    public function itRejectsDetourFactorBelowOne(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new FakeDistanceProvider(0.5);
    }
}
