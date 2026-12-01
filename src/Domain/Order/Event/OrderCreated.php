<?php

declare(strict_types=1);

namespace App\Domain\Order\Event;

use App\Domain\Order\OrderStatus;

/**
 * Доменное событие: заказ создан.
 *
 * Публикуется в той же транзакции, что и запись заказа: подписчики увидят
 * событие только вместе с заказом (Outbox — пункт 26).
 */
final readonly class OrderCreated
{
    public function __construct(
        public string $orderId,
        public string $number,
        public string $trackingCode,
        public string $senderId,
        public OrderStatus $status,
        public \DateTimeImmutable $occurredAt,
    ) {
    }
}
