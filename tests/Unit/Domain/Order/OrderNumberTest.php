<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Order;

use App\Domain\Order\Exception\InvalidOrderNumber;
use App\Domain\Order\OrderNumber;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Номер заказа: формат CRG-ГГГГ-NNNNNN и границы последовательности.
 */
final class OrderNumberTest extends TestCase
{
    #[Test]
    public function itBuildsFromSequence(): void
    {
        $number = OrderNumber::fromSequence(123, 2026);

        self::assertSame('CRG-2026-000123', $number->value());
        self::assertSame(2026, $number->year());
        self::assertSame(123, $number->sequence());
        self::assertTrue($number->equals(OrderNumber::fromString('CRG-2026-000123')));
    }

    #[Test]
    public function itRejectsWrongFormat(): void
    {
        $this->expectException(InvalidOrderNumber::class);

        (void) OrderNumber::fromString('CRG-26-123');
    }

    #[Test]
    public function itRejectsSequenceOutOfBounds(): void
    {
        $this->expectException(InvalidOrderNumber::class);

        (void) OrderNumber::fromSequence(0, 2026);
    }

    #[Test]
    public function itRejectsBadYear(): void
    {
        $this->expectException(InvalidOrderNumber::class);

        (void) OrderNumber::fromSequence(1, 26);
    }
}
