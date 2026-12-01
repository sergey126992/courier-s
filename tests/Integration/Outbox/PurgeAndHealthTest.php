<?php

declare(strict_types=1);

namespace App\Tests\Integration\Outbox;

use App\Infrastructure\Health\Probe\OutboxHealthProbe;
use App\Infrastructure\Outbox\ExpiredRecordsPurger;
use App\Tests\Support\Dispatch\DispatchScenarioTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * Очистка истёкших записей и лаг журнала (пункт 27 плана).
 */
final class PurgeAndHealthTest extends KernelTestCase
{
    use DispatchScenarioTrait;

    #[Test]
    public function itPurgesOnlyExpiredRecords(): void
    {
        $connection = $this->connection();
        $userId = Uuid::v7()->toRfc4122();
        $connection->executeStatement(
            "INSERT INTO users (id, email, password, name, role, email_verified_at, token_version, created_at, updated_at)
             VALUES (:id, :email, 'x', 'Purge', 'sender', NULL, 0, NOW(), NOW())",
            ['id' => $userId, 'email' => 'purge-'.bin2hex(random_bytes(4)).'@example.com'],
        );
        $this->insertIdempotencyKey($connection, $userId, 'expired-key', '-1 hour');
        $this->insertIdempotencyKey($connection, $userId, 'fresh-key', '+1 hour');
        $connection->executeStatement("INSERT INTO inbox_messages (message_id, processed_at) VALUES ('old', NOW() - INTERVAL '30 days')");
        $connection->executeStatement("INSERT INTO inbox_messages (message_id, processed_at) VALUES ('fresh', NOW())");

        $purger = self::getContainer()->get('app.test.expired_records_purger');
        self::assertInstanceOf(ExpiredRecordsPurger::class, $purger);
        $purger->purge();

        self::assertSame(1, (int) $connection->fetchOne("SELECT count(*) FROM idempotency_keys WHERE key = 'fresh-key'"));
        self::assertSame(0, (int) $connection->fetchOne("SELECT count(*) FROM idempotency_keys WHERE key = 'expired-key'"));
        self::assertSame(1, (int) $connection->fetchOne("SELECT count(*) FROM inbox_messages WHERE message_id = 'fresh'"));
        self::assertSame(0, (int) $connection->fetchOne("SELECT count(*) FROM inbox_messages WHERE message_id = 'old'"));
    }

    #[Test]
    public function itReportsOutboxLag(): void
    {
        $connection = $this->connection();
        $connection->executeStatement(
            "INSERT INTO outbox_messages (id, event_type, event_version, payload, correlation_id, occurred_at, available_at, attempts)
             VALUES (:id, 'order.created', 1, '{}', NULL, NOW() - INTERVAL '10 minutes', NOW() - INTERVAL '10 minutes', 0)",
            ['id' => Uuid::v7()->toRfc4122()],
        );

        $probe = self::getContainer()->get(OutboxHealthProbe::class);
        self::assertInstanceOf(OutboxHealthProbe::class, $probe);
        $result = $probe->check();

        self::assertSame('outbox', $result->name);
        self::assertSame(\App\Application\Health\HealthStatus::Fail, $result->status);
        self::assertStringContainsString('lag=', (string) $result->detail);
    }

    private function insertIdempotencyKey(\Doctrine\DBAL\Connection $connection, string $userId, string $key, string $expires): void
    {
        $connection->executeStatement(
            "INSERT INTO idempotency_keys (id, key, request_hash, state, created_at, expires_at, user_id)
             VALUES (:id, :key, 'hash', 'completed', NOW(), NOW() + :expires::interval, :user)",
            ['id' => Uuid::v7()->toRfc4122(), 'key' => $key, 'expires' => $expires, 'user' => $userId],
        );
    }

    private function connection(): \Doctrine\DBAL\Connection
    {
        return $this->dispatchEntityManager()->getConnection();
    }
}
