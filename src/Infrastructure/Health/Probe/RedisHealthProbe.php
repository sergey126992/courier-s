<?php

declare(strict_types=1);

namespace App\Infrastructure\Health\Probe;

use App\Application\Health\HealthCheckResult;
use App\Application\Health\HealthStatus;
use App\Infrastructure\Redis\RedisConnectionFactory;

/**
 * Проверка Redis: соединение и PING.
 */
final readonly class RedisHealthProbe implements HealthProbe
{
    public function __construct(
        private RedisConnectionFactory $connectionFactory,
    ) {
    }

    public function check(): HealthCheckResult
    {
        try {
            $redis = $this->connectionFactory->create();
            $pong = $redis->ping();
        } catch (\Throwable) {
            return new HealthCheckResult('redis', HealthStatus::Fail, 'Redis недоступен.');
        }

        if (true === $pong || 'PONG' === strtoupper((string) $pong)) {
            return new HealthCheckResult('redis', HealthStatus::Ok);
        }

        return new HealthCheckResult('redis', HealthStatus::Fail, 'Redis не ответил на PING.');
    }
}
