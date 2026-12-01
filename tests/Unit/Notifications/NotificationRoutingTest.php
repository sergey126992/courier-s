<?php

declare(strict_types=1);

namespace App\Tests\Unit\Notifications;

use App\Infrastructure\Notifications\Amqp\NotificationRouting;
use App\Infrastructure\Notifications\Amqp\UnroutableEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Маршрутизация события в ключ брокера (пункт 36 плана).
 *
 * Домены приходят из конфигурации, а не из кода: таблица задаётся здесь теми же
 * значениями, что сервис оповещений читает из `NOTIFIER_RABBITMQ_ROUTING`.
 */
final class NotificationRoutingTest extends TestCase
{
    private const string TABLE = 'order=orders,courier=orders,user=contacts,notification=notifications';

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function eventTypes(): iterable
    {
        yield 'создание заказа' => ['order.created', 'orders.order.created'];
        yield 'назначение курьера' => ['order.assigned', 'orders.order.assigned'];
        yield 'забор заказа' => ['order.picked_up', 'orders.order.picked_up'];
        yield 'вручение заказа' => ['order.delivered', 'orders.order.delivered'];
        yield 'провал заказа' => ['order.failed', 'orders.order.failed'];
        yield 'смена контактов' => ['user.contact_changed', 'contacts.user.contact_changed'];
        yield 'обратное событие' => ['notification.sent', 'notifications.notification.sent'];
        yield 'событие курьера' => ['courier.assigned', 'orders.courier.assigned'];
    }

    #[Test]
    #[DataProvider('eventTypes')]
    public function itBuildsRoutingKeyFromEventDomain(string $eventType, string $expected): void
    {
        $routing = NotificationRouting::fromConfig(self::TABLE);

        self::assertSame($expected, $routing->routingKey($eventType));
    }

    #[Test]
    public function itRejectsUnknownDomain(): void
    {
        $routing = NotificationRouting::fromConfig(self::TABLE);

        $this->expectException(UnroutableEvent::class);
        $this->expectExceptionMessage('warehouse');

        $routing->routingKey('warehouse.package_received');
    }

    #[Test]
    public function itRejectsEventTypeWithoutDomain(): void
    {
        $routing = NotificationRouting::fromConfig(self::TABLE);

        $this->expectException(UnroutableEvent::class);

        $routing->routingKey('created');
    }

    #[Test]
    public function itRejectsEmptyTable(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        NotificationRouting::fromConfig('');
    }

    #[Test]
    public function itRejectsDottedDomain(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        NotificationRouting::fromConfig('order=orders.eu');
    }
}
