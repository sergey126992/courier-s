<?php

declare(strict_types=1);

namespace App\Application\Notifications;

/**
 * Строка проекции доставки уведомления (FR-NTF-212).
 *
 * Идентификатор сообщения — ключ идемпотентности: повторная доставка обратного
 * события не создаёт второй строки. `orderId` — UUID заказа нашего монолита;
 * `null` означает, что заказа с таким числовым псевдоидентификатором нет.
 */
final readonly class NotificationDeliveryData
{
    public function __construct(
        public string $messageId,
        public int $notificationId,
        public ?string $orderId,
        public int $recipientId,
        public string $channel,
        public string $status,
        public int $attempt,
        public ?string $errorCode,
        public \DateTimeImmutable $occurredAt,
    ) {
    }
}
