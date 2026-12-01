<?php

declare(strict_types=1);

namespace App\Domain\Order\Event;

use App\Domain\Order\OrderStatus;

/**
 * Доменное событие: статус заказа изменился.
 *
 * Публикуется после успешного перехода. Доставка событий во внешний мир —
 * ответственность инфраструктуры (журнал Outbox появится в пункте 26).
 */
final readonly class OrderStatusChanged
{
    public function __construct(
        public string $orderId,
        public ?OrderStatus $from,
        public OrderStatus $to,
        public \DateTimeImmutable $occurredAt,
        public ?string $authorId,
    ) {
    }
}
