<?php

declare(strict_types=1);

namespace App\Infrastructure\Notifications\Persistence;

use App\Application\Notifications\NotificationDeliveryData;
use App\Application\Notifications\Port\NotificationDeliveryReader;
use App\Application\Notifications\Port\NotificationDeliveryStore;
use App\Application\Notifications\ReadModel\NotificationDeliveryView;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Проекция доставки уведомлений на DBAL (FR-NTF-212).
 *
 * Запись идемпотентна по `message_id`: повторная доставка обратного события
 * не создаёт второй строки. Чтение — последняя доставка по заказу для карточки.
 */
final readonly class DoctrineNotificationDeliveryRepository implements NotificationDeliveryStore, NotificationDeliveryReader
{
    public function __construct(
        private Connection $connection,
        #[Autowire('%courier.timezone%')]
        private string $timezone,
    ) {
    }

    public function save(NotificationDeliveryData $delivery): bool
    {
        $affected = $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO notification_deliveries
                    (message_id, notification_id, order_id, recipient_id, channel, status, attempt, error_code, occurred_at, created_at)
                VALUES
                    (:message_id, :notification_id, :order_id, :recipient_id, :channel, :status, :attempt, :error_code, :occurred_at, NOW())
                ON CONFLICT (message_id) DO NOTHING
                SQL,
            [
                'message_id' => $delivery->messageId,
                'notification_id' => $delivery->notificationId,
                'order_id' => $delivery->orderId,
                'recipient_id' => $delivery->recipientId,
                'channel' => $delivery->channel,
                'status' => $delivery->status,
                'attempt' => $delivery->attempt,
                'error_code' => $delivery->errorCode,
                'occurred_at' => $delivery->occurredAt->format('Y-m-d H:i:s.uP'),
            ],
        );

        return $affected > 0;
    }

    public function latestForOrder(string $orderId): ?NotificationDeliveryView
    {
        $row = $this->connection->fetchAssociative(
            'SELECT channel, status, attempt, error_code, occurred_at
             FROM notification_deliveries
             WHERE order_id = :order
             ORDER BY occurred_at DESC, created_at DESC
             LIMIT 1',
            ['order' => $orderId],
        );

        if (false === $row) {
            return null;
        }

        return new NotificationDeliveryView(
            (string) $row['channel'],
            (string) $row['status'],
            (int) $row['attempt'],
            null === $row['error_code'] ? null : (string) $row['error_code'],
            new \DateTimeImmutable((string) $row['occurred_at']),
            $this->timezone,
        );
    }
}
