<?php

declare(strict_types=1);

namespace App\Application\Shared\Port;

use App\Domain\Shared\Exception\TooManyRequests;

/**
 * Ограничитель частоты запросов.
 *
 * Имя лимитера и ключ (IP, email) выбирает вызывающий слой: Application
 * не знает, откуда берётся ключ, а Infrastructure — как считать.
 */
interface RateLimiter
{
    /**
     * Тратит одну попытку из лимита.
     *
     * @throws TooManyRequests когда лимит исчерпан
     */
    public function consume(string $limiter, string $key): void;
}
