<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Geography;

use App\Domain\Geography\Coordinates;
use App\Domain\Geography\Exception\AddressOutsideServiceArea;
use App\Domain\Geography\Polygon;
use App\Domain\Geography\Zone;
use App\Domain\Geography\ZoneResolver;
use App\Domain\Pricing\Money;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Выбор зоны по координатам: правило не зависит от порядка записей (FR-GEO-117).
 */
final class ZoneResolverTest extends TestCase
{
    #[Test]
    public function itReturnsTheOnlyMatchingZone(): void
    {
        $zone = $this->resolver()->resolve(new Coordinates(55.7500, 37.6200), [self::center()]);

        self::assertSame('center', $zone->code());
    }

    #[Test]
    public function itPrefersSmallerAreaWhenZonesOverlap(): void
    {
        $point = new Coordinates(55.7500, 37.6200);

        // Большая зона содержит точку целиком, но уступает более точной.
        $zone = $this->resolver()->resolve($point, [self::city(), self::center()]);

        self::assertSame('center', $zone->code());
    }

    #[Test]
    public function itIsIndependentOfZoneOrder(): void
    {
        $point = new Coordinates(55.7500, 37.6200);
        $zones = [self::city(), self::center(), self::micro()];

        $forward = $this->resolver()->resolve($point, $zones);
        $backward = $this->resolver()->resolve($point, array_reverse($zones));

        self::assertSame($forward->code(), $backward->code());
        self::assertSame('micro', $forward->code(), 'Самая маленькая зона выигрывает.');
    }

    #[Test]
    public function itBreaksAreaTieBySmallerCode(): void
    {
        $point = new Coordinates(55.7500, 37.6200);

        $zones = [
            $this->zone('beta', 55.74, 37.60, 55.78, 37.66),
            $this->zone('alpha', 55.74, 37.60, 55.78, 37.66),
        ];

        self::assertSame('alpha', $this->resolver()->resolve($point, $zones)->code());
        self::assertSame('alpha', $this->resolver()->resolve($point, array_reverse($zones))->code());
    }

    #[Test]
    public function itIgnoresInactiveZones(): void
    {
        $point = new Coordinates(55.7500, 37.6200);

        $inactiveMicro = $this->zone('micro', 55.745, 37.615, 55.755, 37.625, false);

        self::assertSame('center', $this->resolver()->resolve($point, [$inactiveMicro, self::center()])->code());
    }

    #[Test]
    public function itFailsWhenNoActiveZoneContainsPoint(): void
    {
        try {
            $this->resolver()->resolve(new Coordinates(55.9500, 37.6200), [self::center(), self::city()]);
            self::fail('Ожидалась ошибка «адрес вне зоны обслуживания».');
        } catch (AddressOutsideServiceArea $exception) {
            self::assertSame('ADDRESS_OUTSIDE_SERVICE_AREA', $exception->errorCode());
        }
    }

    #[Test]
    public function itFailsWhenAllMatchingZonesAreInactive(): void
    {
        $this->expectException(AddressOutsideServiceArea::class);

        $this->resolver()->resolve(new Coordinates(55.7500, 37.6200), [self::center(false)]);
    }

    private function resolver(): ZoneResolver
    {
        return new ZoneResolver();
    }

    private static function center(bool $isActive = true): Zone
    {
        return self::zone('center', 55.745, 37.610, 55.760, 37.635, $isActive);
    }

    private static function city(): Zone
    {
        return self::zone('city', 55.60, 37.40, 55.90, 37.90);
    }

    private static function micro(): Zone
    {
        return self::zone('micro', 55.748, 37.615, 55.752, 37.625);
    }

    private static function zone(
        string $code,
        float $minLatitude,
        float $minLongitude,
        float $maxLatitude,
        float $maxLongitude,
        bool $isActive = true,
    ): Zone {
        return new Zone(
            $code,
            'Зона '.$code,
            new Polygon([
                new Coordinates($minLatitude, $minLongitude),
                new Coordinates($minLatitude, $maxLongitude),
                new Coordinates($maxLatitude, $maxLongitude),
                new Coordinates($maxLatitude, $minLongitude),
            ]),
            Money::rub(9900),
            $isActive,
        );
    }
}
