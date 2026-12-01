<?php

declare(strict_types=1);

namespace App\Infrastructure\RateLimiting;

use App\Application\Shared\Port\RateLimiter;
use App\Domain\Shared\Exception\TooManyRequests;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Ограничитель частоты на штатном компоненте RateLimiter.
 *
 * Фабрики лимитов объявлены в config/services.yaml: их лимиты и окна приходят
 * из секции `courier.rate_limits`. Хранилище счётчиков — общий пул кэша
 * (Redis вне тестов), поэтому лимиты общие для всех воркеров.
 */
final readonly class FrameworkRateLimiter implements RateLimiter
{
    /**
     * @param array<string, RateLimiterFactoryInterface> $limiters фабрики лимитов по имени
     */
    public function __construct(
        private array $limiters,
    ) {
    }

    public function consume(string $limiter, string $key): void
    {
        $factory = $this->limiters[$limiter] ?? null;

        if (null === $factory) {
            throw new \InvalidArgumentException(\sprintf('Неизвестный лимит "%s".', $limiter));
        }

        $rateLimit = $factory->create($key)->consume();

        if (!$rateLimit->isAccepted()) {
            $retryAfter = $rateLimit->getRetryAfter()->getTimestamp() - time();

            throw TooManyRequests::retryAfter($retryAfter);
        }
    }
}
