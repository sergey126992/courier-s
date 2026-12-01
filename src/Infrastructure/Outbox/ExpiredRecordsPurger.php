<?php

declare(strict_types=1);

namespace App\Infrastructure\Outbox;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;

/**
 * Удаление истёкших технических записей (пункт 27 плана).
 *
 * Ключи идемпотентности, журнал входящих и токены восстановления пароля живут
 * ограниченное время; сроки берутся из конфигурации, а не из кода.
 */
final readonly class ExpiredRecordsPurger
{
    public function __construct(
        private Connection $connection,
        private LoggerInterface $logger,
        private int $inboxTtlSeconds,
    ) {
    }

    public function purge(): void
    {
        $counts = [
            'idempotency_keys' => $this->connection->executeStatement('DELETE FROM idempotency_keys WHERE expires_at < NOW()'),
            'inbox_messages' => $this->connection->executeStatement(
                'DELETE FROM inbox_messages WHERE processed_at < NOW() - (:ttl * INTERVAL \'1 second\')',
                ['ttl' => $this->inboxTtlSeconds],
            ),
            'password_reset_tokens' => $this->purgeredResetTokens(),
        ];

        $this->logger->info('Expired records purged', $counts);
    }

    /**
     * Токены восстановления пароля истекают по сроку из конфигурации.
     */
    private function purgeredResetTokens(): int
    {
        try {
            return (int) $this->connection->executeStatement('DELETE FROM password_reset_tokens WHERE expires_at < NOW()');
        } catch (\Doctrine\DBAL\Exception) {
            // Таблицы может не быть в узкой конфигурации базы: чистка не критична.
            return 0;
        }
    }
}
