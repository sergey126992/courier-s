<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\RequestId;

/**
 * Идентификатор текущего запроса.
 *
 * Слушатель заполняет его на kernel.request, декоратор логгера читает,
 * чтобы добавить request_id в каждую запись.
 */
final class RequestIdContext
{
    private ?string $requestId = null;

    public function set(string $requestId): void
    {
        $this->requestId = $requestId;
    }

    public function get(): ?string
    {
        return $this->requestId;
    }
}
