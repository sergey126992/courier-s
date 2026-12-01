<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing;

use App\Application\Pricing\StrategyDeliveryEstimator;
use App\Domain\Identity\TransportType;
use App\Domain\Pricing\Contracts\DeliveryEstimateStrategy;
use App\Domain\Pricing\Distance;
use App\Domain\Pricing\EstimateInput;
use App\Domain\Pricing\Exception\UnsupportedTransport;
use App\Domain\Pricing\Parcel;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;

/**
 * Выбор стратегии: ключ — значение транспорта, неизвестный транспорт — доменное исключение.
 */
final class StrategyDeliveryEstimatorTest extends TestCase
{
    #[Test]
    public function itFailsWithDomainExceptionWhenNoStrategySupportsTheTransport(): void
    {
        $estimator = new StrategyDeliveryEstimator($this->locator([]));

        $this->expectException(UnsupportedTransport::class);
        $this->expectExceptionMessage('car');

        $estimator->estimate($this->input(TransportType::Car));
    }

    #[Test]
    public function itGetsTheStrategyByTransportKey(): void
    {
        $strategy = $this->createMock(DeliveryEstimateStrategy::class);
        $strategy->expects(self::once())->method('estimate')->willThrowException(new \RuntimeException('strategy called'));

        $estimator = new StrategyDeliveryEstimator($this->locator(['car' => $strategy]));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('strategy called');

        $estimator->estimate($this->input(TransportType::Car));
    }

    #[Test]
    public function itRejectsServiceThatDoesNotImplementTheContract(): void
    {
        $estimator = new StrategyDeliveryEstimator($this->locator(['car' => new \stdClass()]));

        $this->expectException(\LogicException::class);

        $estimator->estimate($this->input(TransportType::Car));
    }

    /**
     * @param array<string, mixed> $services
     */
    private function locator(array $services): ContainerInterface
    {
        $locator = $this->createStub(ContainerInterface::class);
        $locator->method('has')->willReturnCallback(static fn (string $id): bool => isset($services[$id]));
        $locator->method('get')->willReturnCallback(static function (string $id) use ($services): mixed {
            if (!isset($services[$id])) {
                throw new class('not found') extends \RuntimeException implements NotFoundExceptionInterface {};
            }

            return $services[$id];
        });

        return $locator;
    }

    private function input(TransportType $transport): EstimateInput
    {
        return new EstimateInput(
            $transport,
            null,
            Distance::fromKilometers(1.5),
            new Parcel(1500, 20, 20, 10),
            new \DateTimeImmutable('2026-03-01 10:00:00'),
        );
    }
}
