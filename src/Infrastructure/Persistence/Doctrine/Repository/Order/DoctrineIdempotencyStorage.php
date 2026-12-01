<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository\Order;

use App\Application\Order\IdempotencyRecord;
use App\Application\Order\IdempotencyState;
use App\Application\Order\Port\IdempotencyStorage;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Uid\Uuid;

/**
 * Хранилище ключей идемпотентности на PostgreSQL.
 *
 * Занятие ключа — один атомарный `INSERT ... ON CONFLICT DO NOTHING`:
 * два одновременных запроса с одним ключом не могут оба стать владельцами.
 * Ключ скоупится пользователем, поэтому разные отправители не мешают друг другу
 * (FR-ORD-108). Записи живут ограниченное время (FR-ORD-112).
 */
final readonly class DoctrineIdempotencyStorage implements IdempotencyStorage
{
    public function __construct(
        private Connection $connection,
        private ClockInterface $clock,
        #[Autowire('%courier.idempotency.ttl%')]
        private int $ttlSeconds,
    ) {
    }

    public function begin(string $userId, string $key, string $requestHash): IdempotencyRecord
    {
        $now = $this->clock->now();
        $expiresAt = $now->modify(\sprintf('+%d seconds', $this->ttlSeconds));

        $inserted = $this->connection->executeStatement(
            'INSERT INTO idempotency_keys (id, user_id, key, request_hash, state, created_at, expires_at) '
            .'VALUES (:id, :user_id, :key, :request_hash, :state, :created_at, :expires_at) '
            .'ON CONFLICT (user_id, key) DO NOTHING',
            [
                'id' => Uuid::v7()->toRfc4122(),
                'user_id' => $userId,
                'key' => $key,
                'request_hash' => $requestHash,
                'state' => IdempotencyState::InProgress->value,
                'created_at' => $now,
                'expires_at' => $expiresAt,
            ],
            [
                'created_at' => Types::DATETIMETZ_IMMUTABLE,
                'expires_at' => Types::DATETIMETZ_IMMUTABLE,
            ],
        );

        if (1 === $inserted) {
            return new IdempotencyRecord($key, $requestHash, IdempotencyState::InProgress, true);
        }

        return $this->read($userId, $key)
            ?? throw new \RuntimeException('Ключ идемпотентности занят, но запись не найдена.');
    }

    public function complete(IdempotencyRecord $record, int $responseCode, string $responseBody): void
    {
        $this->connection->executeStatement(
            'UPDATE idempotency_keys SET state = :state, response_code = :code, response_body = :body WHERE key = :key AND request_hash = :hash AND state = :in_progress',
            [
                'state' => IdempotencyState::Completed->value,
                'code' => $responseCode,
                'body' => $responseBody,
                'key' => $record->key,
                'hash' => $record->requestHash,
                'in_progress' => IdempotencyState::InProgress->value,
            ],
        );
    }

    public function release(IdempotencyRecord $record): void
    {
        $this->connection->executeStatement(
            'DELETE FROM idempotency_keys WHERE key = :key AND request_hash = :hash AND state = :state',
            [
                'key' => $record->key,
                'hash' => $record->requestHash,
                'state' => IdempotencyState::InProgress->value,
            ],
        );
    }

    private function read(string $userId, string $key): ?IdempotencyRecord
    {
        $row = $this->connection->fetchAssociative(
            'SELECT key, request_hash, state, response_code, response_body FROM idempotency_keys WHERE user_id = :user_id AND key = :key',
            ['user_id' => $userId, 'key' => $key],
        );

        if (!\is_array($row)) {
            return null;
        }

        $code = $row['response_code'] ?? null;
        $body = $row['response_body'] ?? null;

        return new IdempotencyRecord(
            (string) $row['key'],
            (string) $row['request_hash'],
            IdempotencyState::from((string) $row['state']),
            false,
            is_numeric($code) ? (int) $code : null,
            \is_string($body) ? $body : null,
        );
    }
}
