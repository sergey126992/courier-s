<?php

declare(strict_types=1);

namespace App\Application\Messaging\Message;

/**
 * Входящее событие сервиса оповещений: `notification.sent` / `notification.failed`.
 *
 * Обрабатывается идемпотентно через журнал входящих сообщений (FR-NTF-212).
 * Числовые идентификаторы — сервиса оповещений: заказ переводится в UUID
 * нашего монолита проекцией, номер уведомления и получателя остаются числами.
 */
final readonly class ProcessNotificationOutcome
{
    public function __construct(
        public string $messageId,
        public string $status,
        public string $notificationId,
        public ?int $orderNotifierId = null,
        public ?int $recipientId = null,
        public ?string $channel = null,
        public ?int $attempt = null,
        public ?string $errorCode = null,
        public ?string $occurredAt = null,
        public ?string $reason = null,
    ) {
    }
}
