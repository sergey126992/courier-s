<?php

declare(strict_types=1);

namespace App\Infrastructure\Notifications\Amqp;

use App\Application\Messaging\Message\ProcessNotificationOutcome;
use App\Application\Outbox\Port\ContractChecker;

/**
 * Обратное событие сервиса оповещений → сообщение обработчика.
 *
 * Конверт проверяется тем же валидатором, что и исходящие события: неизвестный
 * тип или версия дают `EVENT_CONTRACT_UNKNOWN`, нарушение схемы —
 * `EVENT_CONTRACT_INVALID`. Нечитаемое тело — `EVENT_BODY_INVALID`.
 * Значения полей в код причины и лог не попадают.
 */
final readonly class NotificationOutcomeMapper
{
    public const string BODY_INVALID = 'EVENT_BODY_INVALID';

    private const array STATUSES = ['sent', 'failed'];

    public function __construct(
        private ContractChecker $contracts,
    ) {
    }

    /**
     * @throws NotificationOutcomeRejected если конверт не принят
     */
    public function map(string $body): ProcessNotificationOutcome
    {
        try {
            $data = json_decode($body, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new NotificationOutcomeRejected(self::BODY_INVALID, null);
        }

        if (!\is_array($data)) {
            throw new NotificationOutcomeRejected(self::BODY_INVALID, null);
        }

        $eventType = $data['event_type'] ?? null;

        if (!\is_string($eventType) || '' === $eventType) {
            throw new NotificationOutcomeRejected(self::BODY_INVALID, null);
        }

        $error = $this->contracts->check($eventType, $data);

        if (null !== $error) {
            throw new NotificationOutcomeRejected($error, $eventType);
        }

        $messageId = $data['message_id'] ?? null;
        $payload = $data['payload'] ?? null;

        if (!\is_string($messageId) || !\is_array($payload)) {
            throw new NotificationOutcomeRejected(self::BODY_INVALID, $eventType);
        }

        $status = $payload['status'] ?? null;
        $notificationId = $payload['notification_id'] ?? null;
        $orderId = $payload['order_id'] ?? null;
        $recipientId = $payload['recipient_id'] ?? null;
        $channel = $payload['channel'] ?? null;
        $attempt = $payload['attempt'] ?? null;
        $occurredAt = $payload['occurred_at'] ?? null;
        $errorCode = $payload['error_code'] ?? null;

        if (!\is_string($status) || !\in_array($status, self::STATUSES, true)
            || !\is_int($notificationId) || $notificationId < 1
            || !\is_int($orderId) || $orderId < 1
            || !\is_int($recipientId) || $recipientId < 1
            || !\is_string($channel) || '' === $channel
            || !\is_int($attempt) || $attempt < 1
            || !\is_string($occurredAt) || '' === $occurredAt
            || (null !== $errorCode && !\is_string($errorCode))
        ) {
            throw new NotificationOutcomeRejected(self::BODY_INVALID, $eventType);
        }

        return new ProcessNotificationOutcome(
            messageId: $messageId,
            status: $status,
            notificationId: (string) $notificationId,
            orderNotifierId: $orderId,
            recipientId: $recipientId,
            channel: $channel,
            attempt: $attempt,
            errorCode: $errorCode,
            occurredAt: $occurredAt,
            reason: $errorCode,
        );
    }
}
