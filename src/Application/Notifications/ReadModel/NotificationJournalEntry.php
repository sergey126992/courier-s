<?php

declare(strict_types=1);

namespace App\Application\Notifications\ReadModel;

/**
 * Строка журнала уведомлений сервиса (US-15).
 *
 * Персональных данных в строке нет: получатель представлен ролью и числовым
 * псевдоидентификатором, текст сообщения и адреса не передаются вовсе
 * (ЧТЗ «Сервис оповещений», раздел 8.2).
 */
final readonly class NotificationJournalEntry
{
    public function __construct(
        public int $id,
        public string $eventType,
        public string $channel,
        public int $recipientId,
        public string $recipientRole,
        public string $status,
        public int $attempts,
        public ?string $errorCode,
        public string $createdAt,
    ) {
    }
}
