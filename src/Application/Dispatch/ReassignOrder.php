<?php

declare(strict_types=1);

namespace App\Application\Dispatch;

use App\Application\Order\Port\OrderRepository;
use App\Application\Order\Port\OrderStatusTransitions;
use App\Domain\Dispatch\Assignment;
use App\Domain\Order\Exception\OrderStatusTransitionNotAllowed;
use App\Domain\Order\OrderStatus;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Переназначение курьера после неудачной попытки (FR-DSP-138).
 *
 * Порядок шагов: заказ возвращается из «не выполнен» в «создан», затем
 * подбирается новый курьер. Прежняя строка назначения остаётся в истории
 * и не перезаписывается — каждая попытка это отдельная запись.
 */
final readonly class ReassignOrder
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private OrderRepository $orders,
        private OrderStatusTransitions $transitions,
        private AssignCourier $assignCourier,
    ) {
    }

    /**
     * @throws OrderStatusTransitionNotAllowed заказ не в статусе «не выполнен»
     */
    public function __invoke(ReassignCommand $command): Assignment
    {
        return $this->entityManager->wrapInTransaction(function () use ($command): Assignment {
            $order = $this->orders->get($command->orderId);

            if (OrderStatus::Failed !== $order->status()) {
                throw OrderStatusTransitionNotAllowed::make($order->status(), OrderStatus::Created);
            }

            $this->transitions->apply(
                $order->id(),
                OrderStatus::Created,
                $command->author,
                $command->reason ?? 'Переназначение после неудачной попытки',
            );

            return ($this->assignCourier)(new AssignCourierCommand(
                $command->orderId,
                $command->courierId,
                $command->strategy,
                $command->author,
                $command->reason,
            ));
        });
    }
}
