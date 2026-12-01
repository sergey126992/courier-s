<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Pricing;

use App\Domain\Identity\TransportType;
use App\Domain\Pricing\BreakdownCode;
use App\Domain\Pricing\BreakdownLine;
use App\Domain\Pricing\Distance;
use App\Domain\Pricing\Exception\BreakdownMismatch;
use App\Domain\Pricing\Exception\CurrencyMismatch;
use App\Domain\Pricing\Money;
use App\Domain\Pricing\PriceQuote;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Результат расчёта: сумма строк обязана совпадать с итогом (FR-PRC-125).
 */
final class PriceQuoteTest extends TestCase
{
    #[Test]
    public function itAcceptsMatchingBreakdown(): void
    {
        $quote = $this->quote(Money::rub(15000), [
            new BreakdownLine(BreakdownCode::Base, 'Базовая ставка', Money::rub(9900)),
            new BreakdownLine(BreakdownCode::Distance, '4.2 км', Money::rub(5100)),
        ]);

        self::assertSame(15000, $quote->total()->amount());
        self::assertCount(2, $quote->lines());
        self::assertSame(9900, $quote->line(BreakdownCode::Base)?->amount()->amount());
        self::assertNull($quote->line(BreakdownCode::Parking));
    }

    #[Test]
    public function itRejectsBreakdownThatDoesNotMatchTotal(): void
    {
        $this->expectException(BreakdownMismatch::class);

        $this->quote(Money::rub(15000), [
            new BreakdownLine(BreakdownCode::Base, 'Базовая ставка', Money::rub(9900)),
            new BreakdownLine(BreakdownCode::Distance, '4.2 км', Money::rub(5000)),
        ]);
    }

    #[Test]
    public function itRejectsLineInAnotherCurrency(): void
    {
        $this->expectException(CurrencyMismatch::class);

        $this->quote(Money::rub(10000), [
            new BreakdownLine(BreakdownCode::Base, 'Базовая ставка', Money::fromMinor(10000, 'USD')),
        ]);
    }

    #[Test]
    public function itKeepsZeroLinesToShowThePriceStructure(): void
    {
        $quote = $this->quote(Money::rub(9900), [
            new BreakdownLine(BreakdownCode::Base, 'Базовая ставка', Money::rub(9900)),
            new BreakdownLine(BreakdownCode::Surge, 'Надбавка за час пик', Money::rub(0)),
        ]);

        self::assertCount(2, $quote->lines());
        self::assertTrue($quote->line(BreakdownCode::Surge)?->amount()->isZero());
    }

    /**
     * @param list<BreakdownLine> $lines
     */
    private function quote(Money $total, array $lines): PriceQuote
    {
        return new PriceQuote(TransportType::OnFoot, null, Distance::fromKilometers(4.2), 18, $total, $lines);
    }
}
