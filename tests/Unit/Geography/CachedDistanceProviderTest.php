<?php

declare(strict_types=1);

namespace App\Tests\Unit\Geography;

use App\Domain\Geography\Coordinates;
use App\Domain\Geography\Exception\DistanceProviderUnavailable;
use App\Infrastructure\Geography\CachedDistanceProvider;
use App\Tests\Support\Geography\CountingDistanceProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

/**
 * Кэш-декоратор расстояний: повторный запрос не идёт в провайдер (FR-GEO-124).
 */
final class CachedDistanceProviderTest extends TestCase
{
    private const int TTL_SECONDS = 3600;

    private const int PRECISION = 4;

    #[Test]
    public function itDoesNotCallProviderTwiceForTheSamePair(): void
    {
        $inner = new CountingDistanceProvider(2.5);
        $provider = $this->provider($inner);

        $first = $provider->distanceKm(new Coordinates(55.7558, 37.6173), new Coordinates(55.8000, 37.6000));
        $second = $provider->distanceKm(new Coordinates(55.7558, 37.6173), new Coordinates(55.8000, 37.6000));

        self::assertSame(2.5, $first);
        self::assertSame(2.5, $second);
        self::assertSame(1, $inner->calls(), 'Второй запрос обязан прийти из кэша.');
    }

    #[Test]
    public function itTreatsReversedPairAsTheSameRequest(): void
    {
        $inner = new CountingDistanceProvider(3.0);
        $provider = $this->provider($inner);
        $from = new Coordinates(55.7558, 37.6173);
        $to = new Coordinates(55.8000, 37.6000);

        $provider->distanceKm($from, $to);
        $provider->distanceKm($to, $from);

        self::assertSame(1, $inner->calls());
    }

    #[Test]
    public function itKeepsCloseButDifferentPairsSeparate(): void
    {
        $inner = new CountingDistanceProvider(4.0);
        $provider = $this->provider($inner);

        // Разница в третьем знаке после запятой: при точности четыре знака это разные точки.
        $provider->distanceKm(new Coordinates(55.7558, 37.6173), new Coordinates(55.8000, 37.6000));
        $provider->distanceKm(new Coordinates(55.7558, 37.6173), new Coordinates(55.8005, 37.6000));

        self::assertSame(2, $inner->calls(), 'Кэш не должен путать близкие, но разные пары.');
    }

    #[Test]
    public function itDoesNotSwallowProviderFailure(): void
    {
        $provider = $this->provider(new CountingDistanceProvider(null));

        try {
            $provider->distanceKm(new Coordinates(55.7558, 37.6173), new Coordinates(55.8000, 37.6000));
            self::fail('Ожидалась ошибка недоступности провайдера.');
        } catch (DistanceProviderUnavailable $exception) {
            self::assertSame('DISTANCE_PROVIDER_UNAVAILABLE', $exception->errorCode());
        }
    }

    #[Test]
    public function itDoesNotCacheFailure(): void
    {
        $inner = new CountingDistanceProvider(null);
        $provider = $this->provider($inner);
        $from = new Coordinates(55.7558, 37.6173);
        $to = new Coordinates(55.8000, 37.6000);

        foreach ([1, 2] as $ignored) {
            try {
                $provider->distanceKm($from, $to);
            } catch (DistanceProviderUnavailable) {
                // Ожидаемо: неудачный расчёт не попадает в кэш.
            }
        }

        self::assertSame(2, $inner->calls(), 'Ошибка не должна кэшироваться как результат.');
    }

    #[Test]
    public function itBuildsKeyFromRoundedCoordinates(): void
    {
        $key = CachedDistanceProvider::key(
            new Coordinates(55.755812, 37.617299),
            new Coordinates(55.800001, 37.600049),
            self::PRECISION,
        );

        self::assertSame('distance.55.7558,37.6173.55.8000,37.6000', $key);
    }

    private function provider(CountingDistanceProvider $inner): CachedDistanceProvider
    {
        return new CachedDistanceProvider(
            $inner,
            new ArrayAdapter(),
            new LockFactory(new InMemoryStore()),
            self::TTL_SECONDS,
            self::PRECISION,
            2.0,
        );
    }
}
