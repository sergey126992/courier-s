<?php

declare(strict_types=1);

namespace App\Application\Order\Port;

use App\Application\Order\IdempotencyRecord;

/**
 * Порт хранилища ключей идемпотентности (FR-ORD-108…112).
 *
 * Занятие ключа атомарно: два одновременных запроса с одним ключом не могут
 * оба получить «свой» ключ — второй увидит запись первого и получит конфликт.
 */
interface IdempotencyStorage
{
    /**
     * Пытается занять ключ и возвращает запись: свою (`owned = true`)
     * или уже существующую.
     */
    public function begin(string $userId, string $key, string $requestHash): IdempotencyRecord;

    /**
     * Сохраняет результат выполнения для повторов.
     */
    public function complete(IdempotencyRecord $record, int $responseCode, string $responseBody): void;

    /**
     * Освобождает ключ: неуспешный запрос можно повторить.
     */
    public function release(IdempotencyRecord $record): void;
}
