<?php

declare(strict_types=1);

namespace App\Infrastructure\Redis;

/**
 * Создаёт соединение с Redis по DSN из окружения.
 *
 * Ошибки не содержат DSN и паролей: наружу уходит только факт недоступности.
 */
final readonly class RedisConnectionFactory
{
    private const float CONNECT_TIMEOUT_SECONDS = 0.3;

    public function __construct(
        private string $dsn,
    ) {
    }

    public function create(): \Redis
    {
        $parts = parse_url($this->dsn);

        if (false === $parts || !isset($parts['host'])) {
            throw new \RuntimeException('Некорректный адрес Redis.');
        }

        $redis = new \Redis();
        $redis->connect($parts['host'], $parts['port'] ?? 6379, self::CONNECT_TIMEOUT_SECONDS);

        if (isset($parts['pass'])) {
            $redis->auth($parts['pass']);
        }

        return $redis;
    }
}
