<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Pricing;

use App\Domain\Pricing\Exception\CurrencyMismatch;
use App\Domain\Pricing\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Деньги: минорные единицы, неизменяемость, валюты и округление (FR-PRC-101…106).
 */
final class MoneyTest extends TestCase
{
    #[Test]
    public function itAddsAndSubtractsInTheSameCurrency(): void
    {
        $sum = Money::rub(9900)->plus(Money::rub(2000));

        self::assertSame(11900, $sum->amount());
        self::assertSame('RUB', $sum->currency());
        self::assertSame(7900, $sum->minus(Money::rub(4000))->amount());
    }

    #[Test]
    public function itKeepsImmutability(): void
    {
        $base = Money::rub(1000);
        (void) $base->plus(Money::rub(500));
        (void) $base->multipliedBy(3);

        self::assertSame(1000, $base->amount(), 'Операции не меняют исходную сумму.');
    }

    #[Test]
    public function itRejectsOperationsBetweenCurrencies(): void
    {
        $rub = Money::rub(1000);
        $usd = Money::fromMinor(1000, 'USD');

        $this->expectException(CurrencyMismatch::class);
        $this->expectExceptionMessage('валюты сумм различаются');

        (void) $rub->plus($usd);
    }

    #[Test]
    public function itRejectsComparisonBetweenCurrencies(): void
    {
        $this->expectException(CurrencyMismatch::class);

        Money::rub(1000)->compareTo(Money::fromMinor(1000, 'USD'));
    }

    /**
     * @return iterable<string, array{int, float, int}>
     */
    public static function roundingCases(): iterable
    {
        // Округление «половина вверх», симметричное для отрицательных сумм.
        yield 'ровно половина вверх' => [1000, 0.5, 500];
        yield '0.5 копейки вверх' => [1, 0.5, 1];
        yield '0.49 копейки вниз' => [1, 0.49, 0];
        yield 'отрицательная половина вниз по модулю' => [-1000, 0.5, -500];
        yield 'отрицательная 0.5 копейки' => [-1, 0.5, -1];
        yield 'коэффициент 0.1' => [14900, 0.1, 1490];
        yield 'процент 0.15' => [39800, 0.15, 5970];
    }

    #[Test]
    #[DataProvider('roundingCases')]
    public function itRoundsHalfUp(int $amount, float $coefficient, int $expected): void
    {
        self::assertSame($expected, Money::rub($amount)->multipliedBy($coefficient)->amount());
    }

    #[Test]
    public function itComparesAndChecksZero(): void
    {
        self::assertSame(0, Money::rub(500)->compareTo(Money::rub(500)));
        self::assertSame(-1, Money::rub(400)->compareTo(Money::rub(500)));
        self::assertSame(1, Money::rub(600)->compareTo(Money::rub(500)));
        self::assertTrue(Money::rub(0)->isZero());
        self::assertFalse(Money::rub(1)->isZero());
        self::assertTrue(Money::rub(500)->equals(Money::rub(500)));
    }

    #[Test]
    public function itFormatsForHumansWithoutChangingTheValue(): void
    {
        $money = Money::rub(149050);

        self::assertSame('1 490,50 ₽', $money->format());
        self::assertSame(149050, $money->amount());
        self::assertSame('-1,05 ₽', Money::rub(-105)->format());
    }
}
