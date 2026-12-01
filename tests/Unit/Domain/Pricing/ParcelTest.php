<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Pricing;

use App\Domain\Pricing\Exception\InvalidParcel;
use App\Domain\Pricing\Money;
use App\Domain\Pricing\Parcel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Посылка: положительный вес и габариты (FR-PRC-111…114).
 */
final class ParcelTest extends TestCase
{
    #[Test]
    public function itKeepsWeightDimensionsAndDeclaredValue(): void
    {
        $parcel = new Parcel(1500, 30, 20, 10, Money::rub(500000));

        self::assertSame(1500, $parcel->weightGrams());
        self::assertSame(30, $parcel->lengthCm());
        self::assertSame(20, $parcel->widthCm());
        self::assertSame(10, $parcel->heightCm());
        self::assertSame(500000, $parcel->declaredValue()?->amount());
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function invalidWeights(): iterable
    {
        yield 'ноль' => [0];
        yield 'отрицательный' => [-1];
    }

    #[Test]
    #[DataProvider('invalidWeights')]
    public function itRejectsNonPositiveWeight(int $weight): void
    {
        $this->expectException(InvalidParcel::class);

        new Parcel($weight, 10, 10, 10);
    }

    #[Test]
    public function itRejectsNonPositiveDimension(): void
    {
        $this->expectException(InvalidParcel::class);
        $this->expectExceptionMessage('Габарит');

        new Parcel(1000, 10, 0, 10);
    }

    #[Test]
    public function itComparesWeightWithTheLimitInclusively(): void
    {
        $parcel = new Parcel(3000, 10, 10, 10);

        self::assertFalse($parcel->exceedsWeight(3000), 'Вес, равный пределу, допускается.');
        self::assertTrue($parcel->exceedsWeight(2999));
    }
}
