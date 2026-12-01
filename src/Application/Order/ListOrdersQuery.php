<?php

declare(strict_types=1);

namespace App\Application\Order;

use App\Domain\Order\OrderStatus;

/**
 * Условия выборки списка заказов.
 *
 * `senderId` = null означает «все заказы»: так список видит диспетчер,
 * отправитель всегда получает только свои заказы.
 */
final readonly class ListOrdersQuery
{
    /**
     * @param list<OrderStatus> $statuses
     */
    public function __construct(
        public ?string $senderId,
        public array $statuses,
        public ?\DateTimeImmutable $from,
        public ?\DateTimeImmutable $to,
        public ?OrderCursor $cursor,
        public int $limit,
        public bool $backward = false,
    ) {
    }
}
