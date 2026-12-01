<?php

declare(strict_types=1);

namespace App\Application\Order;

/**
 * Запись ключа идемпотентности: хеш запроса и сохранённый ответ.
 *
 * `owned` показывает, занял ли ключ текущий запрос: чужую запись можно
 * только прочитать (повтор), но не переписать.
 */
final readonly class IdempotencyRecord
{
    public function __construct(
        public string $key,
        public string $requestHash,
        public IdempotencyState $state,
        public bool $owned,
        public ?int $responseCode = null,
        public ?string $responseBody = null,
    ) {
    }

    public function isReplay(): bool
    {
        return IdempotencyState::Completed === $this->state;
    }
}
