<?php

declare(strict_types=1);

namespace App\Application\Order;

use App\Application\Order\Port\OrderRepository;
use App\Application\Order\Port\OrderStatusTransitions;
use App\Domain\Order\Order;
use App\Domain\Order\OrderStatus;
use App\Domain\Order\TransitionAuthor;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Отмена заказа до забора посылки (FR-ORD-124, FR-ORD-128, FR-ORD-129).
 *
 * Право на действие проверяет Voter до вызова сценария: отправитель отменяет
 * только свой заказ, диспетчер и администратор — любой. Чужой заказ неотличим
 * от несуществующего (FR-ORD-135), поэтому отказ в правах превращается в 404
 * на уровне HTTP-слоя. Переход и запись истории выполняются в одной транзакции.
 */
final readonly class CancelOrder
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private OrderRepository $orders,
        private OrderStatusTransitions $transitions,
    ) {
    }

    /**
     * @throws \App\Domain\Order\Exception\OrderNotFound заказ не найден
     * @throws \DomainException                          переход запрещён правилами статусов
     */
    public function __invoke(string $orderId, TransitionAuthor $author, ?string $reason = null): Order
    {
        return $this->entityManager->wrapInTransaction(function () use ($orderId, $author, $reason): Order {
            // Заказ обязан существовать: права на него уже проверены Voter'ом.
            $this->orders->get($orderId);

            $this->transitions->apply($orderId, OrderStatus::Cancelled, $author, $reason);

            return $this->orders->get($orderId);
        });
    }
}
