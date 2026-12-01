<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Pricing;

use App\Domain\Pricing\DeliveryWindow;
use App\Domain\Pricing\Exception\InvalidDeliveryWindow;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Окно доставки: начало строго раньше конца (FR-PRC-121…122).
 */
final class DeliveryWindowTest extends TestCase
{
    #[Test]
    public function itComputesTheEndOfTheWindow(): void
    {
        $requestedAt = new \DateTimeImmutable('2026-03-01 10:00:00');
        $window = new DeliveryWindow($requestedAt, 45);

        self::assertSame($requestedAt, $window->requestedAt());
        self::assertSame(45, $window->etaMinutes());
        self::assertSame('2026-03-01 10:45:00', $window->arrivesAt()->format('Y-m-d H:i:s'));
        self::assertTrue($window->arrivesAt() > $window->requestedAt());
    }

    #[Test]
    public function itRejectsNonPositiveForecast(): void
    {
        $this->expectException(InvalidDeliveryWindow::class);

        new DeliveryWindow(new \DateTimeImmutable(), 0);
    }

    #[Test]
    public function itRejectsNegativeForecast(): void
    {
        $this->expectException(InvalidDeliveryWindow::class);

        new DeliveryWindow(new \DateTimeImmutable(), -5);
    }
}
