<?php

declare(strict_types=1);

namespace App\Infrastructure\Outbox;

use App\Application\Outbox\Port\OutboxStore;
use App\Application\Shared\Port\Clock;
use App\Infrastructure\Notifications\EventPayloadFactory;
use Doctrine\DBAL\Connection;

/**
 * Журнал исходящих событий на DBAL.
 *
 * Запись в текущей транзакции, пачка — `SELECT … FOR UPDATE SKIP LOCKED`:
 * параллельные публикаторы не пересекаются на одних и тех же строках.
 */
final readonly class DoctrineOutboxStore implements OutboxStore
{
    public function __construct(
        private Connection $connection,
        private Clock $clock,
        private EventPayloadFactory $payloads,
    ) {
    }

    public function enqueue(object $event, array $name, string $messageId, ?string $correlationId): void
    {
        $now = $this->clock->now();
        $built = $this->payloads->build($event, $name, $messageId, $correlationId, $now);

        $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO outbox_messages (id, event_type, event_version, payload, correlation_id, occurred_at, available_at, attempts)
                VALUES (:id, :type, :version, :payload, :correlation, :occurred_at, :occurred_at, 0)
                SQL,
            [
                'id' => $messageId,
                'type' => $name['type'],
                'version' => $name['version'],
                'payload' => json_encode($built['envelope'], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
                'correlation' => $correlationId,
                'occurred_at' => $built['occurred_at']->format('Y-m-d H:i:s.uP'),
            ],
        );
    }

    public function claimBatch(int $limit): array
    {
        $sql = <<<'SQL'
            SELECT id, event_type, event_version, payload, correlation_id, attempts, occurred_at
            FROM outbox_messages
            -- Время сравниваем по часам приложения (Clock), а не по часам сервера БД:
            -- часы контейнеров расходятся, а тесты подменяют Clock.
            WHERE published_at IS NULL AND available_at <= :now
            ORDER BY occurred_at
            LIMIT :limit
            FOR UPDATE SKIP LOCKED
            SQL;

        $rows = $this->connection->fetchAllAssociative($sql, [
            'limit' => $limit,
            'now' => $this->clock->now()->format('Y-m-d H:i:s.uP'),
        ]);

        return array_map(fn (array $row): array => [
            'id' => (string) $row['id'],
            'event_type' => (string) $row['event_type'],
            'event_version' => (int) $row['event_version'],
            'payload' => json_decode((string) $row['payload'], true, flags: \JSON_THROW_ON_ERROR),
            'correlation_id' => null === $row['correlation_id'] ? null : (string) $row['correlation_id'],
            'attempts' => (int) $row['attempts'],
            'occurred_at' => (string) $row['occurred_at'],
        ], $rows);
    }

    public function markPublished(string $id): void
    {
        $this->connection->executeStatement(
            'UPDATE outbox_messages SET published_at = NOW(), last_error = NULL WHERE id = :id AND published_at IS NULL',
            ['id' => $id],
        );
    }

    public function markFailed(string $id, string $error, int $attempts, \DateTimeImmutable $availableAt): void
    {
        $this->connection->executeStatement(
            'UPDATE outbox_messages SET last_error = :error, attempts = :attempts, available_at = :available_at WHERE id = :id',
            ['id' => $id, 'error' => $error, 'attempts' => $attempts, 'available_at' => $availableAt->format('Y-m-d H:i:s.uP')],
        );
    }

    public function statistics(\DateTimeImmutable $now): array
    {
        $row = $this->connection->fetchAssociative(
            <<<'SQL'
                SELECT COALESCE(EXTRACT(EPOCH FROM (CAST(:now AS timestamptz) - MIN(occurred_at)))::int, 0) AS lag_seconds,
                       COUNT(*) FILTER (WHERE published_at IS NULL AND last_error IS NULL) AS pending,
                       COUNT(*) FILTER (WHERE last_error IS NOT NULL) AS failed
                FROM outbox_messages
                WHERE published_at IS NULL
                SQL,
            ['now' => $now->format('Y-m-d H:i:s.uP')],
        );

        if (false === $row) {
            return ['lag_seconds' => 0, 'pending' => 0, 'failed' => 0];
        }

        return [
            'lag_seconds' => max(0, (int) $row['lag_seconds']),
            'pending' => (int) $row['pending'],
            'failed' => (int) $row['failed'],
        ];
    }
}
