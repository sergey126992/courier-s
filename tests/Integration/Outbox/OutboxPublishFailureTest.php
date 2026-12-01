<?php

declare(strict_types=1);

namespace App\Tests\Integration\Outbox;

use App\Application\Shared\Port\EventBus;
use App\Infrastructure\Notifications\Amqp\EventPublishFailed;
use App\Infrastructure\Notifications\OutboxPublisher;
use App\Tests\Support\Dispatch\DispatchScenarioTrait;
use App\Tests\Support\IdentityScenarioTrait;
use App\Tests\Support\Order\OrderScenarioTrait;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Сбой шины не теряет событие (пункт 36 плана, FR-NTF-202).
 *
 * Брокера в тестах нет: шина подменяется реализацией, которая всегда бросает
 * ошибку публикации. Публикатор обязан продвинуть попытку, записать код ошибки
 * и оставить строку в журнале — повтор случится по расписанию с паузой.
 */
final class OutboxPublishFailureTest extends KernelTestCase
{
    use DispatchScenarioTrait;
    use IdentityScenarioTrait;
    use OrderScenarioTrait;

    #[Test]
    public function unreachableBrokerAdvancesAttemptAndKeepsRow(): void
    {
        // Сущности настоящие: конверт по договору v1 требует числовых
        // псевдоидентификаторов из базы.
        $this->zone('center');
        $senderId = $this->actor('publish-fail@example.com');
        $order = $this->createOrder($senderId);

        $dispatcher = self::getContainer()->get('app.test.domain_event_dispatcher');
        self::assertInstanceOf(\App\Domain\Shared\DomainEventDispatcher::class, $dispatcher);
        $dispatcher->dispatch(new \App\Domain\Order\Event\OrderCreated(
            $order->id(),
            $order->number()->value(),
            $order->trackingCode()->value(),
            $senderId,
            $order->status(),
            new \DateTimeImmutable(),
        ));

        $bus = new class implements EventBus {
            public int $calls = 0;

            public function publish(string $stream, array $envelope): void
            {
                ++$this->calls;

                throw new EventPublishFailed('Брокер недоступен.');
            }
        };

        $publisher = new OutboxPublisher(
            $this->connection(),
            self::getContainer()->get('app.test.outbox_store'),
            self::getContainer()->get('app.test.contract_checker'),
            $bus,
            self::getContainer()->get('app.test.lock_factory'),
            self::getContainer()->get('app.test.clock'),
            new NullLogger(),
            100,
            10,
            30,
        );

        self::assertSame(0, $publisher->publishBatch(), 'Пачка считается неопубликованной.');
        self::assertSame(1, $bus->calls, 'Публикатор обратился к шине один раз.');

        $row = $this->connection()->fetchAssociative(
            "SELECT id, last_error, attempts, published_at, available_at
             FROM outbox_messages
             WHERE event_type = 'order.created'
             ORDER BY occurred_at DESC LIMIT 1",
        );
        self::assertIsArray($row, 'Строка журнала не потеряна.');
        self::assertSame('EVENT_PUBLISH_FAILED', (string) $row['last_error']);
        self::assertSame(1, (int) $row['attempts']);
        self::assertNull($row['published_at']);
        self::assertNotNull($row['available_at']);

        // Строка повторится по расписанию, а не в этом же проходе.
        self::assertSame(0, $publisher->publishBatch());
        self::assertSame(1, $bus->calls);
    }

    private function connection(): Connection
    {
        return $this->dispatchEntityManager()->getConnection();
    }
}
