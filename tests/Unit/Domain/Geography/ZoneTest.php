<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Geography;

use App\Domain\Geography\Coordinates;
use App\Domain\Geography\Exception\InvalidZone;
use App\Domain\Geography\Polygon;
use App\Domain\Geography\Zone;
use App\Domain\Pricing\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Зона обслуживания: код нормализуется, граница и ставка неизменяемы.
 */
final class ZoneTest extends TestCase
{
    #[Test]
    public function itNormalizesCodeToLowerCase(): void
    {
        $zone = new Zone('Center', 'Центр', self::square(), Money::rub(14900));

        self::assertSame('center', $zone->code());
        self::assertTrue($zone->hasCode('CENTER'), 'Код сравнивается без учёта регистра.');
        self::assertTrue($zone->hasCode('center'));
        self::assertFalse($zone->hasCode('north'));
    }

    #[Test]
    public function itTrimsName(): void
    {
        $zone = new Zone('center', '  Центр  ', self::square(), Money::rub(14900));

        self::assertSame('Центр', $zone->name());
    }

    #[Test]
    #[DataProvider('invalidCodes')]
    public function itRejectsInvalidCode(string $code): void
    {
        $this->expectException(InvalidZone::class);

        new Zone($code, 'Центр', self::square(), Money::rub(14900));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidCodes(): iterable
    {
        yield 'пустой' => [''];
        yield 'один символ' => ['c'];
        yield 'пробел внутри' => ['ce nter'];
        yield 'кириллица' => ['центр'];
        yield 'дефис в начале' => ['-center'];
        yield 'слишком длинный' => [str_repeat('a', 33)];
    }

    #[Test]
    public function itRejectsEmptyName(): void
    {
        $this->expectException(InvalidZone::class);

        new Zone('center', '   ', self::square(), Money::rub(14900));
    }

    #[Test]
    public function itAnswersAboutItsBoundary(): void
    {
        $zone = new Zone('center', 'Центр', self::square(), Money::rub(14900));

        self::assertTrue($zone->contains(new Coordinates(55.7500, 37.6200)));
        self::assertFalse($zone->contains(new Coordinates(55.9000, 37.6200)));
        self::assertGreaterThan(0.0, $zone->areaSquareKm());
        self::assertTrue($zone->isActive());
        self::assertSame(14900, $zone->baseFee()->amount());
    }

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
