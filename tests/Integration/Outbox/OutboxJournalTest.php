<?php

declare(strict_types=1);

namespace App\Tests\Integration\Outbox;

use App\Application\Messaging\Message\ProcessNotificationOutcome;
use App\Application\Shared\Port\EventBus;
use App\Infrastructure\Notifications\OutboxPublisher;
use App\Infrastructure\Outbox\InboxStore;
use App\Tests\Support\Dispatch\DispatchScenarioTrait;
use App\Tests\Support\IdentityScenarioTrait;
use App\Tests\Support\Order\OrderScenarioTrait;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * Журнал Outbox/Inbox (пункт 26 плана).
 *
 * Проверяется главное: событие живёт в той же транзакции, публикатор помечает
 * пачку ровно один раз, а битый контракт не теряет событие.
 */
final class OutboxJournalTest extends KernelTestCase
{
    use DispatchScenarioTrait;
    use IdentityScenarioTrait;
    use OrderScenarioTrait;

    #[Test]
    public function itRollsBackOutboxRowTogetherWithBusinessChange(): void
    {
        $this->zone('center');
        $senderId = $this->actor('outbox-rollback@example.com');
        $order = $this->createOrder($senderId);

        self::assertSame(0, $this->outboxCount(), 'До транзакции журнал пуст');

        $connection = $this->connection();
        $connection->beginTransaction();

        try {
            $this->transitions()->apply($order->id(), \App\Domain\Order\OrderStatus::Cancelled, new \App\Domain\Order\TransitionAuthor($senderId, \App\Domain\Identity\Role::Sender));
            self::assertSame(1, $this->outboxCount(), 'Внутри транзакции событие видно');
        } finally {
            $connection->rollBack();
        }

        // Откат бизнес-изменения откатывает и событие: потери/фантома нет.
        self::assertSame(0, $this->outboxCount());
    }

    #[Test]
    public function itPublishesBatchExactlyOnce(): void
    {
        // Событие с контрактом: назначение курьера публикуется в шину.
        // Сущности настоящие: числовые псевдоидентификаторы берутся из базы.
        $this->zone('center');
        $senderId = $this->actor('outbox-publish@example.com');
        $order = $this->createOrder($senderId);
        $courierId = $this->courierWithProfile('outbox-publish-courier@example.com');
        $this->activeAssignment($order->id(), $courierId);

        $assignmentId = (string) $this->connection()->fetchOne(
            'SELECT id FROM assignments WHERE order_id = :order',
            ['order' => $order->id()],
        );

        $dispatcher = self::getContainer()->get('app.test.domain_event_dispatcher');
        self::assertInstanceOf(\App\Domain\Shared\DomainEventDispatcher::class, $dispatcher);
        $dispatcher->dispatch(new \App\Domain\Dispatch\Event\CourierAssigned(
            $assignmentId,
            $order->id(),
            'TRK-OUTBOX-0001',
            $senderId,
            $courierId,
            'nearest',
            new \DateTimeImmutable(),
        ));

        $publisher = self::getContainer()->get('app.test.outbox_publisher');
        self::assertInstanceOf(OutboxPublisher::class, $publisher);
        $bus = self::getContainer()->get('app.test.event_bus');
        self::assertInstanceOf(EventBus::class, $bus);

        $first = $publisher->publishBatch();
        $second = $publisher->publishBatch();

        self::assertSame(1, $first, 'Первая пачка публикует событие');
        self::assertSame(0, $second, 'Повтор не публикует ту же строку');
        self::assertSame(1, $this->publishedCount());
    }

    #[Test]
    public function itKeepsEventWithUnknownContractAndReportsCode(): void
    {
        $this->zone('center');
        $senderId = $this->actor('outbox-unknown@example.com');
        $order = $this->createOrder($senderId);

        // OrderStatusChanged не имеет контракта уведомления: событие остаётся
        // в журнале с кодом EVENT_CONTRACT_UNKNOWN, а не теряется.
        $this->transitions()->apply($order->id(), \App\Domain\Order\OrderStatus::Cancelled, new \App\Domain\Order\TransitionAuthor($senderId, \App\Domain\Identity\Role::Sender));

        $publisher = self::getContainer()->get('app.test.outbox_publisher');
        self::assertInstanceOf(OutboxPublisher::class, $publisher);
        $publisher->publishBatch();

        $row = $this->connection()->fetchAssociative(
            "SELECT published_at, last_error, attempts FROM outbox_messages
             WHERE event_type LIKE 'unknown.%'
             ORDER BY occurred_at DESC LIMIT 1",
        );
        self::assertIsArray($row);
        self::assertNull($row['published_at']);
        self::assertSame('EVENT_CONTRACT_UNKNOWN', (string) $row['last_error']);
        self::assertSame(1, (int) $row['attempts']);
    }

    #[Test]
    public function itProcessesIncomingNotificationOutcomeOnce(): void
    {
        $handler = self::getContainer()->get(\App\Infrastructure\Messaging\Handler\ProcessNotificationOutcomeHandler::class);
        self::assertInstanceOf(\App\Infrastructure\Messaging\Handler\ProcessNotificationOutcomeHandler::class, $handler);
        $inbox = self::getContainer()->get('app.test.inbox_store');
        self::assertInstanceOf(InboxStore::class, $inbox);

        $messageId = Uuid::v7()->toRfc4122();
        $message = new ProcessNotificationOutcome($messageId, 'sent', 'notification-1', recipientId: 1, channel: 'email');

        $handler($message);
        $handler($message);

        self::assertSame(1, (int) $this->connection()->fetchOne('SELECT count(*) FROM inbox_messages WHERE message_id = :id', ['id' => $messageId]));
        self::assertSame(1, (int) $this->connection()->fetchOne('SELECT count(*) FROM notification_deliveries WHERE message_id = :id', ['id' => $messageId]));
    }

    private function outboxCount(): int
    {
        return (int) $this->connection()->fetchOne('SELECT count(*) FROM outbox_messages');
    }

    private function publishedCount(): int
    {
        return (int) $this->connection()->fetchOne('SELECT count(*) FROM outbox_messages WHERE published_at IS NOT NULL');
    }

    private function transitions(): \App\Application\Order\Port\OrderStatusTransitions
    {
        $transitions = self::getContainer()->get('app.test.order_status_transitions');
        self::assertInstanceOf(\App\Application\Order\Port\OrderStatusTransitions::class, $transitions);

        return $transitions;
    }

    private function connection(): Connection
    {
        return $this->dispatchEntityManager()->getConnection();
    }
}
