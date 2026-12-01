<?php

declare(strict_types=1);

namespace App\Infrastructure\Workflow\Guard;

use App\Domain\Order\Exception\OrderStatusTransitionNotAllowed;
use App\Domain\Order\OrderStatus;
use App\Infrastructure\Persistence\Doctrine\Entity\Order\OrderRecord;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\GuardEvent;

/**
 * Вручение невозможно без забора посылки (FR-ORD-122, сценарий 12).
 *
 * Конфигурация Workflow уже не включает переход `deliver` вне места `picked_up`,
 * но правило продублировано явно: это инвариант бизнеса, и он не должен
 * зависеть только от правки YAML.
 */
#[AsEventListener(event: 'workflow.order.guard.deliver')]
final readonly class DeliveryRequiresPickupGuard
{
    /**
     * @param GuardEvent<object> $event
     */
    public function __invoke(GuardEvent $event): void
    {
        $subject = $event->getSubject();

        if (!$subject instanceof OrderRecord) {
            return;
        }

        if (OrderStatus::PickedUp !== $subject->status()) {
            throw OrderStatusTransitionNotAllowed::make($subject->status(), OrderStatus::Delivered);
        }
    }
}
