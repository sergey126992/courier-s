<?php

declare(strict_types=1);

namespace App\Application\Notifications;

use App\Application\Messaging\Message\ProcessNotificationOutcome;
use App\Application\Notifications\Port\NotificationDeliveryStore;
use App\Application\Notifications\Port\NotifierIdentifiers;
use App\Application\Outbox\Port\InboxJournal;
use Psr\Log\LoggerInterface;

/**
 * Обратное событие сервиса оповещений → проекция доставки (FR-NTF-212).
 *
 * Идемпотентность — по журналу входящих: повтор с тем же `message_id`
 * не даёт второго эффекта. Числовой `order_id` сервиса переводится в UUID
 * нашего заказа; если заказа нет, проекция пишется с `order_id = NULL`,
 * а факт фиксируется в журнале — событие не теряется.
 */
final readonly class RecordNotificationOutcome
{
    private const array STATUSES = ['sent', 'failed'];

    public function __construct(
        private InboxJournal $inbox,
        private NotificationDeliveryStore $deliveries,
        private NotifierIdentifiers $notifierIdentifiers,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(ProcessNotificationOutcome $message): void
    {
        if ($this->inbox->isProcessed($message->messageId)) {
            return;
        }

        $this->inbox->markProcessed($message->messageId);

        $status = \in_array($message->status, self::STATUSES, true) ? $message->status : 'failed';
        $orderId = null === $message->orderNotifierId
            ? null
            : $this->notifierIdentifiers->orderUuid($message->orderNotifierId);

        if (null !== $message->orderNotifierId && null === $orderId) {
            $this->logger->warning('Notification outcome refers to an unknown order', [
                'order_notifier_id' => $message->orderNotifierId,
                'message_id' => $message->messageId,
            ]);
        }

        $this->deliveries->save(new NotificationDeliveryData(
            $message->messageId,
            (int) $message->notificationId,
            $orderId,
            $message->recipientId ?? 0,
            $message->channel ?? '',
            $status,
            $message->attempt ?? 1,
            $message->errorCode,
            $this->occurredAt($message),
        ));
    }

    private function occurredAt(ProcessNotificationOutcome $message): \DateTimeImmutable
    {
        if (null !== $message->occurredAt && '' !== $message->occurredAt) {
            try {
                return new \DateTimeImmutable($message->occurredAt);
            } catch (\Exception) {
                // Некорректная дата не теряет событие: берём момент обработки.
            }
        }

        return new \DateTimeImmutable();
    }
}
