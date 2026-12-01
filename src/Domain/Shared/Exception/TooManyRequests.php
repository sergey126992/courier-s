<?php

declare(strict_types=1);

namespace App\Domain\Shared\Exception;

use App\Domain\Exception\DomainException;

/**
 * Превышено ограничение частоты запросов.
 *
 * Домен не знает про HTTP: он сообщает код и через сколько секунд
 * имеет смысл повторить попытку, а заголовок Retry-After ставит HTTP-слой.
 */
final class TooManyRequests extends DomainException
{
    private function __construct(
        string $message,
        private readonly int $retryAfterSeconds,
    ) {
        parent::__construct($message, 'RATE_LIMITED');
    }

    public static function retryAfter(int $retryAfterSeconds): self
    {
        return new self('Превышено ограничение частоты запросов.', max(1, $retryAfterSeconds));
    }

    public function retryAfterSeconds(): int
    {
        return $this->retryAfterSeconds;
    }
}
