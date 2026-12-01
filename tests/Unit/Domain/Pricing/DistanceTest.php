<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Pricing;

use App\Domain\Pricing\Distance;
use App\Domain\Pricing\Exception\InvalidDistance;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Расстояние: неотрицательное, точность до сотых (FR-PRC-113).
 */
final class DistanceTest extends TestCase
{
    #[Test]
    #[DataProvider('validDistances')]
    public function itAcceptsHundredths(float $kilometers, string $label): void
    {
        $distance = Distance::fromKilometers($kilometers);

        self::assertSame($label, $distance->label());
    }

    /**
     * @return iterable<string, array{float, string}>
     */
    public static function validDistances(): iterable
    {
        yield 'ноль' => [0.0, '0.0 км'];
        yield 'одна цифра' => [4.2, '4.2 км'];
        yield 'сотые' => [4.25, '4.25 км'];
        yield 'целое' => [7.0, '7.0 км'];
    }

    #[Test]
    #[DataProvider('invalidDistances')]
    public function itRejectsInvalidDistance(float $kilometers): void
    {
        $this->expectException(InvalidDistance::class);

        (void) Distance::fromKilometers($kilometers);
    }

    /**
     * @return iterable<string, array{float}>
     */
    public static function invalidDistances(): iterable
    {
        yield 'отрицательное' => [-0.5];
        yield 'три знака после запятой' => [1.234];
    }

    #[Test]
    public function itComparesWithLimitInclusively(): void
    {
        $distance = Distance::fromKilometers(2.0);

        self::assertFalse($distance->exceeds(2.0), 'Расстояние, равное радиусу, допускается.');
        self::assertTrue(Distance::fromKilometers(2.01)->exceeds(2.0));
    }
}
