<?php

declare(strict_types=1);

namespace App\Tests\Integration\Order;

use App\Application\Order\Port\OrderStatusTransitions;
use App\Domain\Identity\Role;
use App\Domain\Order\Exception\OrderStatusHistoryIsImmutable;
use App\Domain\Order\Exception\OrderStatusTransitionNotAllowed;
use App\Domain\Order\OrderStatus;
use App\Domain\Order\TransitionAuthor;
use App\Infrastructure\Outbox\OutboxDomainEventDispatcher;
use App\Infrastructure\Persistence\Doctrine\Entity\Order\OrderStatusHistoryRecord;
use App\Tests\Support\Order\OrderScenarioTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Смена статуса через Workflow: допустимые пары, запреты по ролям,
 * история переходов и доменные события (ЧТЗ 5.2, FR-ORD-121…129).
 */
final class OrderTransitionsTest extends KernelTestCase
{
    use OrderScenarioTrait;

    #[Test]
    #[DataProvider('allowedTransitions')]
    public function itAllowsEveryDeclaredTransition(OrderStatus $from, OrderStatus $to, string $actorRole): void
    {
        self::bootKernel();
        $senderId = $this->actor('allowed@example.com');
        $this->zone();
        $order = $this->createOrder($senderId);

        $this->applyPath($order->id(), $from, $senderId);

        $author = new TransitionAuthor($senderId, Role::from($actorRole));
        $transition = $this->transitions()->apply($order->id(), $to, $author, 'Тестовый переход');

        self::assertSame($from, $transition->from());
        self::assertSame($to, $transition->to());
        self::assertSame($to, $this->orders()->get($order->id())->status());
    }

    /**
     * Допустимые пары ЧТЗ 5.2 и роль автора, которой разрешён переход.
     *
     * @return iterable<string, array{OrderStatus, OrderStatus, string}>
     */
    public static function allowedTransitions(): iterable
    {
        yield 'created → assigned' => [OrderStatus::Created, OrderStatus::Assigned, Role::Dispatcher->value];
        yield 'created → cancelled' => [OrderStatus::Created, OrderStatus::Cancelled, Role::Sender->value];
        yield 'assigned → accepted' => [OrderStatus::Assigned, OrderStatus::Accepted, Role::Courier->value];
        yield 'assigned → cancelled' => [OrderStatus::Assigned, OrderStatus::Cancelled, Role::Dispatcher->value];
        yield 'accepted → picked_up' => [OrderStatus::Accepted, OrderStatus::PickedUp, Role::Courier->value];
        yield 'accepted → cancelled' => [OrderStatus::Accepted, OrderStatus::Cancelled, Role::Sender->value];
        yield 'picked_up → delivered' => [OrderStatus::PickedUp, OrderStatus::Delivered, Role::Courier->value];
        yield 'picked_up → failed' => [OrderStatus::PickedUp, OrderStatus::Failed, Role::Courier->value];
        yield 'delivered → closed' => [OrderStatus::Delivered, OrderStatus::Closed, Role::Admin->value];
        yield 'failed → created' => [OrderStatus::Failed, OrderStatus::Created, Role::Dispatcher->value];
    }

    #[Test]
    public function itRejectsForbiddenTransitionWithDomainError(): void
    {
        self::bootKernel();
        $senderId = $this->actor('forbidden@example.com');
        $this->zone();
        $order = $this->createOrder($senderId);

        try {
            $this->transitions()->apply($order->id(), OrderStatus::Delivered, new TransitionAuthor($senderId, Role::Sender));
            self::fail('Ожидалась ошибка недопустимого перехода.');
        } catch (OrderStatusTransitionNotAllowed $exception) {
            self::assertSame('created', $exception->from());
            self::assertSame('delivered', $exception->to());
        }

        self::assertSame(OrderStatus::Created, $this->orders()->get($order->id())->status());
    }

    #[Test]
    public function itRejectsDeliveryWithoutPickup(): void
    {
        self::bootKernel();
        $senderId = $this->actor('no-pickup@example.com');
        $this->zone();
        $order = $this->createOrder($senderId);
        $this->applyPath($order->id(), OrderStatus::Accepted, $senderId);

        $this->expectException(OrderStatusTransitionNotAllowed::class);

        $this->transitions()->apply($order->id(), OrderStatus::Delivered, new TransitionAuthor($senderId, Role::Courier));
    }

    #[Test]
    public function itRejectsCancellationAfterPickup(): void
    {
        self::bootKernel();
        $senderId = $this->actor('late-cancel@example.com');
        $this->zone();
        $order = $this->createOrder($senderId);
        $this->applyPath($order->id(), OrderStatus::PickedUp, $senderId);

        $this->expectException(OrderStatusTransitionNotAllowed::class);

        $this->transitions()->apply($order->id(), OrderStatus::Cancelled, new TransitionAuthor($senderId, Role::Sender), 'Поздно');
    }

    #[Test]
    public function itRejectsSenderWhoCancelsForeignOrder(): void
    {
        self::bootKernel();
        $ownerId = $this->actor('owner@example.com');
        $strangerId = $this->actor('stranger@example.com');
        $this->zone();
        $order = $this->createOrder($ownerId);

        $this->expectException(AccessDeniedException::class);

        $this->transitions()->apply($order->id(), OrderStatus::Cancelled, new TransitionAuthor($strangerId, Role::Sender));
    }

    #[Test]
    public function itRejectsCourierAssigningOrder(): void
    {
        self::bootKernel();
        $senderId = $this->actor('courier-assign@example.com');
        $courierId = $this->actor('courier@example.com', Role::Courier);
        $this->zone();
        $order = $this->createOrder($senderId);

        $this->expectException(AccessDeniedException::class);

        $this->transitions()->apply($order->id(), OrderStatus::Assigned, new TransitionAuthor($courierId, Role::Courier));
    }

    #[Test]
    public function itKeepsHistoryImmutable(): void
    {
        self::bootKernel();
        $senderId = $this->actor('history@example.com');
        $this->zone();
        $order = $this->createOrder($senderId);

        $this->transitions()->apply($order->id(), OrderStatus::Cancelled, new TransitionAuthor($senderId, Role::Sender), 'Клиент передумал');

        /** @var OrderStatusHistoryRecord $history */
        $history = $this->entityManager()->getRepository(OrderStatusHistoryRecord::class)->findAll()[0];

        $property = new \ReflectionProperty(OrderStatusHistoryRecord::class, 'reason');
        $property->setValue($history, 'Подмена причины');

        try {
            $this->entityManager()->flush();
            self::fail('Изменение истории обязано быть запрещено.');
        } catch (OrderStatusHistoryIsImmutable $exception) {
            self::assertSame('ORDER_STATUS_HISTORY_IS_IMMUTABLE', $exception->errorCode());
        }
    }

    #[Test]
    public function itForbidsDeletingHistory(): void
    {
        self::bootKernel();
        $senderId = $this->actor('history-delete@example.com');
        $this->zone();
        $order = $this->createOrder($senderId);

        $this->transitions()->apply($order->id(), OrderStatus::Cancelled, new TransitionAuthor($senderId, Role::Sender));

        /** @var OrderStatusHistoryRecord $history */
        $history = $this->entityManager()->getRepository(OrderStatusHistoryRecord::class)->findAll()[0];

        $this->expectException(OrderStatusHistoryIsImmutable::class);

        $this->entityManager()->remove($history);
        $this->entityManager()->flush();
    }

    #[Test]
    #[DataProvider('authors')]
    public function itRecordsTransitionAuthor(Role $role): void
    {
        self::bootKernel();
        $senderId = $this->actor('author-sender@example.com');
        $dispatcherId = $this->actor('author-dispatcher@example.com', Role::Dispatcher);
        $courierId = $this->actor('author-courier@example.com', Role::Courier);
        $this->zone();
        $order = $this->createOrder($senderId);

        $actorId = match ($role) {
            Role::Sender => $senderId,
            Role::Dispatcher => $dispatcherId,
            default => $courierId,
        };

        // Курьер действует на этапе исполнения, остальные — на этапе создания заказа.
        $target = match ($role) {
            Role::Courier => OrderStatus::Accepted,
            default => OrderStatus::Cancelled,
        };

        if (Role::Courier === $role) {
            $this->applyPath($order->id(), OrderStatus::Assigned, $senderId);
        }

        $this->transitions()->apply($order->id(), $target, new TransitionAuthor($actorId, $role), 'Отмена курьером');

        /** @var list<OrderStatusHistoryRecord> $records */
        $records = $this->entityManager()->getRepository(OrderStatusHistoryRecord::class)->findAll();
        $history = $records[\count($records) - 1];

        self::assertSame($actorId, $history->authorId(), 'Автор перехода записан верно.');
        self::assertSame($target, $history->toStatus());
        self::assertSame('Отмена курьером', $history->reason());
    }

    /**
     * @return iterable<string, array{Role}>
     */
    public static function authors(): iterable
    {
        yield 'отправитель' => [Role::Sender];
        yield 'диспетчер' => [Role::Dispatcher];
        yield 'курьер' => [Role::Courier];
    }

    #[Test]
    public function itPublishesDomainEventAfterTransition(): void
    {
        self::bootKernel();
        $senderId = $this->actor('event@example.com');
        $this->zone();
        $order = $this->createOrder($senderId);

        $this->transitions()->apply($order->id(), OrderStatus::Cancelled, new TransitionAuthor($senderId, Role::Sender));

        // Событие уходит в журнал исходящих в той же транзакции (пункт 26).
        /** @var OutboxDomainEventDispatcher $dispatcher */
        $dispatcher = self::getContainer()->get('app.test.domain_event_dispatcher');
        self::assertInstanceOf(OutboxDomainEventDispatcher::class, $dispatcher);

        $connection = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $row = $connection->fetchAssociative(
            'SELECT event_type, payload, correlation_id FROM outbox_messages ORDER BY occurred_at DESC LIMIT 1',
        );

        self::assertIsArray($row);
        self::assertSame('unknown.order_status_changed', (string) $row['event_type']);

        /** @var array<string, mixed> $envelope */
        $envelope = json_decode((string) $row['payload'], true);
        /** @var array<string, mixed> $payload */
        $payload = $envelope['payload'];
        self::assertSame('cancelled', $payload['to']);
        self::assertSame('created', $payload['from']);
        self::assertSame($order->id(), $payload['orderId']);
    }

    /**
     * Доводит заказ до указанного статуса служебной цепочкой переходов.
     */
    private function applyPath(string $orderId, OrderStatus $target, string $senderId): void
    {
        $chain = match ($target) {
            OrderStatus::Created => [],
            OrderStatus::Assigned => [OrderStatus::Assigned],
            OrderStatus::Accepted => [OrderStatus::Assigned, OrderStatus::Accepted],
            OrderStatus::PickedUp => [OrderStatus::Assigned, OrderStatus::Accepted, OrderStatus::PickedUp],
            OrderStatus::Delivered => [OrderStatus::Assigned, OrderStatus::Accepted, OrderStatus::PickedUp, OrderStatus::Delivered],
            OrderStatus::Failed => [OrderStatus::Assigned, OrderStatus::Accepted, OrderStatus::PickedUp, OrderStatus::Failed],
            OrderStatus::Closed => [OrderStatus::Assigned, OrderStatus::Accepted, OrderStatus::PickedUp, OrderStatus::Delivered, OrderStatus::Closed],
            OrderStatus::Cancelled => [OrderStatus::Cancelled],
        };

        foreach ($chain as $step) {
            $role = match ($step) {
                OrderStatus::Assigned => Role::Dispatcher,
                OrderStatus::Closed => Role::Admin,
                default => Role::Courier,
            };

            $this->transitions()->apply($orderId, $step, new TransitionAuthor($senderId, $role));
        }
    }

    private function transitions(): OrderStatusTransitions
    {
        $transitions = self::getContainer()->get('app.test.order_status_transitions');
        self::assertInstanceOf(OrderStatusTransitions::class, $transitions);

        return $transitions;
    }
}
