<?php

declare(strict_types=1);

namespace App\Tests\Integration\Notifications;

use App\Application\Messaging\Message\ProcessNotificationOutcome;
use App\Application\Notifications\Port\NotificationDeliveryReader;
use App\Application\Notifications\RecordNotificationOutcome;
use App\Tests\Support\Dispatch\DispatchScenarioTrait;
use App\Tests\Support\Order\OrderScenarioTrait;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * Проекция доставки уведомлений (пункт 36 плана, FR-NTF-212).
 *
 * Обратное событие приходит с числовым `order_id` сервиса оповещений: проекция
 * связывает его с UUID нашего заказа, повтор с тем же `message_id` второй строки
 * не создаёт, а неизвестный заказ даёт строку с `order_id = NULL`.
 */
final class NotificationDeliveryProjectionTest extends KernelTestCase
{
    use DispatchScenarioTrait;
    use OrderScenarioTrait;

    #[Test]
    public function itProjectsOutcomeOnceAndLinksOrderUuid(): void
    {
        $this->zone('center');
        $senderId = $this->actor('delivery-projection@example.com');
        $order = $this->createOrder($senderId);
        $orderNotifierId = $this->notifierIdForOrder($order->id());

        $message = $this->outcome($orderNotifierId);
        $this->record()($message);
        $this->record()($message);

        $rows = $this->connection()->fetchAllAssociative('SELECT * FROM notification_deliveries');
        self::assertCount(1, $rows, 'Повтор с тем же message_id не создаёт вторую строку.');
        self::assertSame($order->id(), (string) $rows[0]['order_id']);
        self::assertSame('sent', (string) $rows[0]['status']);
        self::assertSame('email', (string) $rows[0]['channel']);
        self::assertSame(7, (int) $rows[0]['recipient_id']);

        $view = $this->reader()->latestForOrder($order->id());
        self::assertNotNull($view);
        self::assertSame('sent', $view->status);
        self::assertSame('email', $view->channel);
        self::assertFalse($view->hasError());
        self::assertNotSame('', $view->occurredAtLabel());
    }

    #[Test]
    public function itKeepsProjectionWithNullOrderForUnknownNumericId(): void
    {
        $message = $this->outcome(999_999);

        $this->record()($message);

        $row = $this->connection()->fetchAssociative(
            'SELECT order_id, status FROM notification_deliveries WHERE message_id = :id',
            ['id' => $message->messageId],
        );
        self::assertIsArray($row);
        self::assertNull($row['order_id'], 'Заказ не найден — проекция пишется с NULL, событие не теряется.');
        self::assertSame('sent', (string) $row['status']);
    }

    private function outcome(int $orderNotifierId): ProcessNotificationOutcome
    {
        return new ProcessNotificationOutcome(
            messageId: Uuid::v7()->toRfc4122(),
            status: 'sent',
            notificationId: '777',
            orderNotifierId: $orderNotifierId,
            recipientId: 7,
            channel: 'email',
            attempt: 1,
            occurredAt: '2026-11-23T18:00:00+03:00',
        );
    }

    private function notifierIdForOrder(string $orderId): int
    {
        $identifiers = self::getContainer()->get('app.test.notifier_identifiers');
        self::assertInstanceOf(\App\Application\Notifications\Port\NotifierIdentifiers::class, $identifiers);

        return $identifiers->forOrder($orderId);
    }

    private function record(): RecordNotificationOutcome
    {
        $record = self::getContainer()->get('app.test.record_notification_outcome');
        self::assertInstanceOf(RecordNotificationOutcome::class, $record);

        return $record;
    }

    private function reader(): NotificationDeliveryReader
    {
        $reader = self::getContainer()->get('app.test.notification_delivery_reader');
        self::assertInstanceOf(NotificationDeliveryReader::class, $reader);

        return $reader;
    }

    private function connection(): Connection
    {
        return $this->dispatchEntityManager()->getConnection();
    }
}
