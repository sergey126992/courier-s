<?php

declare(strict_types=1);

namespace App\Infrastructure\Outbox;

use App\Application\Outbox\Port\InboxJournal;
use Doctrine\DBAL\Connection;

/**
 * Журнал обработанных входящих сообщений (FR-NTF-212).
 *
 * Проверка и отметка идут в одной транзакции с эффектом обработчика:
 * повторная доставка сообщения не создаёт второго эффекта.
 */
final readonly class InboxStore implements InboxJournal
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function isProcessed(string $messageId): bool
    {
        return false !== $this->connection->fetchOne(
            'SELECT 1 FROM inbox_messages WHERE message_id = :id',
            ['id' => $messageId],
        );
    }

    public function markProcessed(string $messageId): void
    {
        $this->connection->executeStatement(
            'INSERT INTO inbox_messages (message_id, processed_at) VALUES (:id, NOW()) ON CONFLICT (message_id) DO NOTHING',
            ['id' => $messageId],
        );
    }
}
