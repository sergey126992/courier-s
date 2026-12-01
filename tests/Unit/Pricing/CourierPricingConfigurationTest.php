<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing;

use App\DependencyInjection\CourierExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Типизированная конфигурация расчёта: опечатки и отрицательные значения
 * останавливают сборку контейнера, а не расчёт конкретного заказа.
 */
final class CourierPricingConfigurationTest extends TestCase
{
    #[Test]
    public function itAcceptsValidConfigurationAndRegistersParams(): void
    {
        $container = $this->compile(['car' => self::validTransport()]);

        self::assertSame(24900, $container->getParameter('courier.pricing.transports.car.base_rate_minor'));
        self::assertSame(['07:00-10:00', '17:00-20:00'], $container->getParameter('courier.pricing.peak_hours'));
    }

    #[Test]
    public function itRejectsNegativeBaseRate(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('base_rate_minor');

        $this->compile(['car' => ['base_rate_minor' => -1] + self::validTransport()]);
    }

    #[Test]
    public function itRejectsNegativeSpeed(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->compile(['car' => ['speed_km_h' => -10.0] + self::validTransport()]);
    }

    #[Test]
    public function itRequiresMandatoryTransportParams(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->compile(['car' => ['max_weight_grams' => 1000]]);
    }

    #[Test]
    public function itRejectsUnknownTransportKey(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->compile(['rocket' => self::validTransport()]);
    }

    #[Test]
    public function itRejectsUnknownLightKindInSpeeds(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('kind_speeds');

        $this->compile(['light' => ['kind_speeds' => ['jetpack' => 30.0]] + self::validTransport()]);
    }

    #[Test]
    public function itRejectsMalformedPeakHourInterval(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->compile(['car' => self::validTransport()], ['7-10']);
    }

    /**
     * @param array<string, array<string, mixed>> $transports
     * @param list<string>|null                   $peakHours
     */
    private function compile(array $transports, ?array $peakHours = null): ContainerBuilder
    {
        $pricing = ['transports' => $transports];

        if (null !== $peakHours) {
            $pricing['peak_hours'] = $peakHours;
        }

        $container = new ContainerBuilder();
        $container->registerExtension(new CourierExtension());
        $container->loadFromExtension('courier', ['pricing' => $pricing]);
        $container->compile();

        return $container;
    }

    /**
     * @return array<string, mixed>
     */
    private static function validTransport(): array
    {
        return [
            'max_weight_grams' => 100000,
            'max_radius_km' => 20.0,
            'base_rate_minor' => 24900,
            'rate_per_km_minor' => 3500,
            'handling_minutes' => 5,
            'speed_km_h' => 25.0,
        ];
    }
}
