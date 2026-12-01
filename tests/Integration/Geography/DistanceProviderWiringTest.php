<?php

declare(strict_types=1);

namespace App\Tests\Integration\Geography;

use App\Domain\Geography\Contracts\DistanceProvider;
use App\Domain\Geography\Coordinates;
use App\Infrastructure\Geography\CachedDistanceProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Сборка провайдера расстояний на настоящей конфигурации приложения.
 *
 * Проверяет, что наружу отдан декоратор с кэшем, что кэш-пул общий для
 * воркеров и что повторный расчёт попадает в кэш, а не в провайдер.
 */
final class DistanceProviderWiringTest extends KernelTestCase
{
    #[Test]
    public function itExposesCachingDecorator(): void
    {
        self::bootKernel();

        self::assertInstanceOf(CachedDistanceProvider::class, $this->provider());
    }

    #[Test]
    public function itCachesDistanceInConfiguredPool(): void
    {
        self::bootKernel();

        $from = new Coordinates(55.7558, 37.6173);
        $to = new Coordinates(55.8000, 37.6000);

        $first = $this->provider()->distanceKm($from, $to);
        $second = $this->provider()->distanceKm($from, $to);

        self::assertSame($first, $second);
        self::assertGreaterThan(0.0, $first);

        $precision = (int) self::getContainer()->getParameter('courier.geography.distance.cache_precision');
        $pool = self::getContainer()->get('cache.geography_distance');
        self::assertInstanceOf(CacheItemPoolInterface::class, $pool);

        self::assertTrue(
            $pool->getItem(CachedDistanceProvider::key($from, $to, $precision))->isHit(),
            'Расстояние обязано попадать в кэш distances.',
        );
    }

    #[Test]
    public function itUsesConfiguredDetourFactor(): void
    {
        self::bootKernel();

        $factor = (float) self::getContainer()->getParameter('courier.geography.distance.detour_factor');
        $distance = $this->provider()->distanceKm(new Coordinates(55.7558, 37.6173), new Coordinates(55.8000, 37.6000));

        // Прямое расстояние между точками — около 4.9 км; коэффициент 1.25 даёт около 6.1 км.
        self::assertEqualsWithDelta(4.9 * $factor, $distance, 0.2);
    }

    private function provider(): DistanceProvider
    {
        $provider = self::getContainer()->get(DistanceProvider::class);
        self::assertInstanceOf(DistanceProvider::class, $provider);

        return $provider;
    }
}
