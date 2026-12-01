<?php

declare(strict_types=1);

namespace App\Infrastructure\Geography;

use App\Domain\Geography\Contracts\DistanceProvider;
use App\Domain\Geography\Coordinates;
use App\Domain\Geography\Exception\DistanceProviderUnavailable;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Lock\LockFactory;

/**
 * Декоратор провайдера расстояний: кэш по паре округлённых координат (FR-GEO-123…127).
 *
 * Декоратор не знает, кто именно считает расстояние: он работает с любым
 * провайдером. Ключ строится по округлённым координатам (точность из
 * конфигурации), поэтому близкие, но разные пары в кэш не попадают. Защита
 * от «промаха стаи» — блокировка на пару координат: пока один обработчик
 * считает, остальные ждут и получают готовое значение из кэша.
 */
final readonly class CachedDistanceProvider implements DistanceProvider
{
    public function __construct(
        private DistanceProvider $inner,
        private CacheItemPoolInterface $cache,
        private LockFactory $lockFactory,
        private int $ttlSeconds,
        private int $precision,
        private float $lockWaitSeconds,
    ) {
    }

    public function distanceKm(Coordinates $from, Coordinates $to): float
    {
        $key = self::key($from, $to, $this->precision);

        $cached = $this->cache->getItem($key);
        $value = $cached->get();

        if ($cached->isHit() && \is_float($value)) {
            return $value;
        }

        $lock = $this->lockFactory->createLock('distance.'.$key, $this->lockWaitSeconds);

        if (!$lock->acquire(true)) {
            throw DistanceProviderUnavailable::because('не удалось получить блокировку расчёта');
        }

        try {
            // Повторная проверка: пока ждали блокировку, значение мог посчитать соседний запрос.
            $cached = $this->cache->getItem($key);
            $value = $cached->get();

            if ($cached->isHit() && \is_float($value)) {
                return $value;
            }

            $distance = $this->askProvider($from, $to);
            $cached->set($distance);
            $cached->expiresAfter($this->ttlSeconds);
            $this->cache->save($cached);

            return $distance;
        } finally {
            $lock->release();
        }
    }

    /**
     * Ключ кэша: округлённые координаты пары, порядок точек не важен.
     *
     * Расстояние симметрично, поэтому A→B и B→A делят одну запись кэша.
     */
    public static function key(Coordinates $from, Coordinates $to, int $precision): string
    {
        $first = self::pointKey($from, $precision);
        $second = self::pointKey($to, $precision);

        return sprintf('distance.%s.%s', min($first, $second), max($first, $second));
    }

    /**
     * Обращение к внутреннему провайдеру: любая причина сбоя становится одной
     * доменной ошибкой, а не «нулевым» расстоянием (FR-GEO-126).
     */
    private function askProvider(Coordinates $from, Coordinates $to): float
    {
        try {
            return $this->inner->distanceKm($from, $to);
        } catch (DistanceProviderUnavailable $exception) {
            throw $exception;
        } catch (\Throwable) {
            throw DistanceProviderUnavailable::because('провайдер расстояний не ответил');
        }
    }

    private static function pointKey(Coordinates $point, int $precision): string
    {
        return sprintf('%.'.$precision.'F,%.'.$precision.'F', $point->latitude(), $point->longitude());
    }
}
