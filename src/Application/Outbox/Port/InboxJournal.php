<?php

declare(strict_types=1);

namespace App\Application\Outbox\Port;

/**
 * Журнал обработанных входящих сообщений (FR-NTF-212).
 *
 * Проверка и отметка идут в одной транзакции с эффектом обработчика:
 * повторная доставка того же `message_id` не даёт второго эффекта.
 */
interface InboxJournal
{
    public function isProcessed(string $messageId): bool;

    public function markProcessed(string $messageId): void;
}
