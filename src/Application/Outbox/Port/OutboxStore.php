<?php

declare(strict_types=1);

namespace App\Application\Outbox\Port;

/**
 * Порт журнала исходящих событий (FR-NTF-201).
 *
 * Запись идёт в текущей транзакции, пачки забираются с блокировкой строк:
 * два публикатора не возьмут одно и то же событие.
 */
interface OutboxStore
{
    /**
     * @param array{type: string, version: int, stream: string, aggregate: string} $name
     */
    public function enqueue(object $event, array $name, string $messageId, ?string $correlationId): void;

    /**
     * @return list<array{id: string, event_type: string, event_version: int, payload: array<string, mixed>, correlation_id: ?string, attempts: int, occurred_at: string}>
     */
    public function claimBatch(int $limit): array;

    public function markPublished(string $id): void;

    public function markFailed(string $id, string $error, int $attempts, \DateTimeImmutable $availableAt): void;

    /**
     * @return array{lag_seconds: int, pending: int, failed: int}
     */
    public function statistics(\DateTimeImmutable $now): array;
}
