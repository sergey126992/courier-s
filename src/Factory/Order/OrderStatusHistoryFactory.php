<?php

declare(strict_types=1);

namespace App\Factory\Order;

use App\Domain\Order\OrderStatus;
use App\Infrastructure\Persistence\Doctrine\Entity\Order\OrderStatusHistoryRecord;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Фабрика строк истории статусов заказа.
 *
 * Таблица только для добавления: записи не меняются и не удаляются, поэтому
 * история демо-заказа пишется полным путём переходов от «создан» до текущего
 * статуса. По умолчанию создаётся первая строка — рождение заказа.
 *
 * @extends PersistentObjectFactory<OrderStatusHistoryRecord>
 */
final class OrderStatusHistoryFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return OrderStatusHistoryRecord::class;
    }

    protected function defaults(): array
    {
        return [
            'id' => Uuid::v7(),
            'order' => OrderFactory::new(),
            'from' => null,
            'to' => OrderStatus::Created,
            'author' => null,
            'occurredAt' => new \DateTimeImmutable('-1 hour'),
            'reason' => null,
        ];
    }
}
