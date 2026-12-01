<?php

declare(strict_types=1);

namespace App\Tests\Unit\Geography;

use App\DependencyInjection\CourierExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Конфигурация расстояний: значения приходят из `courier.geography`, а не из кода,
 * а неверные значения останавливают сборку контейнера.
 */
final class CourierGeographyConfigurationTest extends TestCase
{
    #[Test]
    public function itRegistersDefaultDistanceParameters(): void
    {
        $container = $this->compile([]);

        self::assertSame(1.25, $container->getParameter('courier.geography.distance.detour_factor'));
        self::assertSame(3600, $container->getParameter('courier.geography.distance.cache_ttl'));
        self::assertSame(4, $container->getParameter('courier.geography.distance.cache_precision'));
    }

    #[Test]
    public function itAcceptsCustomValues(): void
    {
        $container = $this->compile(['detour_factor' => 1.4, 'cache_ttl' => 60, 'cache_precision' => 5]);

        self::assertSame(1.4, $container->getParameter('courier.geography.distance.detour_factor'));
        self::assertSame(60, $container->getParameter('courier.geography.distance.cache_ttl'));
        self::assertSame(5, $container->getParameter('courier.geography.distance.cache_precision'));
    }

    #[Test]
    public function itRejectsDetourFactorBelowOne(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('detour_factor');

        $this->compile(['detour_factor' => 0.9]);
    }

    #[Test]
    public function itRejectsZeroCacheTtl(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->compile(['cache_ttl' => 0]);
    }

    #[Test]
    public function itRejectsTooDetailedCacheKey(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->compile(['cache_precision' => 9]);
    }

    #[Test]
    public function itRejectsUnknownDistanceKey(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->compile(['provider' => 'google']);
    }

    /**
     * @param array<string, mixed> $distance
     */
    private function compile(array $distance): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new CourierExtension());
        $container->loadFromExtension('courier', ['geography' => ['distance' => $distance]]);
        $container->compile();

        return $container;
    }
}
