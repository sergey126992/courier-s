<?php

declare(strict_types=1);

namespace App\Application\Dispatch;

use App\Application\Dispatch\Port\AssignmentRepository;
use App\Application\Dispatch\Port\AssignmentStageTransitions;
use App\Application\Order\Port\OrderRepository;
use App\Application\Order\Port\OrderStatusTransitions;
use App\Application\Shared\Port\Clock;
use App\Domain\Dispatch\Assignment;
use App\Domain\Dispatch\AssignmentStage;
use App\Domain\Dispatch\Exception\AssignmentNotFound;
use App\Domain\Dispatch\Exception\AssignmentTransitionNotAllowed;
use App\Domain\Dispatch\FailureReason;
use App\Domain\Order\Event\OrderDelivered;
use App\Domain\Order\Event\OrderFailed;
use App\Domain\Order\Event\OrderPickedUp;
use App\Domain\Order\Order;
use App\Domain\Order\TransitionAuthor;
use App\Domain\Shared\DomainEventDispatcher;
use App\Domain\Tracking\Exception\AssignmentNotActive;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Этапы назначения: принял → забрал → вручил или «не удалось» (FR-DSP-141…150).
 *
 * Одна транзакция на этап: статус назначения, статус заказа (через Workflow
 * заказа), история статусов и доменное событие. Повтор уже применённого
 * действия отклоняется как недопустимый шаг — второй записи истории не будет.
 */
final readonly class AdvanceAssignment
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private AssignmentRepository $assignments,
        private AssignmentStageTransitions $stages,
        private OrderStatusTransitions $orderTransitions,
        private OrderRepository $orders,
        private DomainEventDispatcher $events,
        private Clock $clock,
    ) {
    }

    /**
     * @throws AssignmentNotFound             назначение не найдено или чужое
     * @throws AssignmentNotActive            назначение уже завершено
     * @throws AssignmentTransitionNotAllowed шаг недопустим из текущего статуса
     */
    public function __invoke(
        AssignmentStage $stage,
        string $assignmentId,
        TransitionAuthor $author,
        ?FailureReason $reason = null,
        ?string $comment = null,
    ): Assignment {
        $assignment = $this->assignments->findById($assignmentId) ?? throw AssignmentNotFound::withId($assignmentId);

        // Курьер работает только со своими назначениями: чужое неотличимо от несуществующего.
        if ($assignment->courierId() !== $author->actorId()) {
            throw AssignmentNotFound::withId($assignmentId);
        }

        $current = $assignment->status();
        $required = $stage->requires();

        if ($required === $current) {
            return $this->advance($assignment, $stage, $author, $reason, $comment);
        }

        // Завершённое назначение — это «не в работе», а не «не тот шаг».
        if (!$current->isActive()) {
            throw AssignmentNotActive::because($assignmentId, $current);
        }

        throw AssignmentTransitionNotAllowed::because($current, $required);
    }

    private function advance(
        Assignment $assignment,
        AssignmentStage $stage,
        TransitionAuthor $author,
        ?FailureReason $reason,
        ?string $comment,
    ): Assignment {
        $occurredAt = $this->clock->now();

        $this->entityManager->wrapInTransaction(function () use ($assignment, $stage, $author, $reason, $comment, $occurredAt): void {
            $this->stages->apply($assignment->id(), $stage);

            $this->orderTransitions->apply(
                $assignment->orderId(),
                $stage->orderStatus(),
                $author,
                $this->reasonText($stage, $reason, $comment),
            );

            $event = null;

            if (AssignmentStage::Accept !== $stage) {
                // Заказ нужен только ради реквизитов конверта (tracking_code, sender_id).
                $event = $this->event($stage, $assignment, $this->orders->get($assignment->orderId()), $reason, $occurredAt);
            }

            if (null !== $event) {
                $this->events->dispatch($event);
            }
        });

        return $this->assignments->findById($assignment->id()) ?? $assignment;
    }

    /**
     * Причина неудачи сохраняется в истории статусов заказа (FR-DSP-148).
     */
    private function reasonText(AssignmentStage $stage, ?FailureReason $reason, ?string $comment): ?string
    {
        if (AssignmentStage::Fail !== $stage || null === $reason) {
            return null;
        }

        $text = $reason->value;

        return null === $comment || '' === trim($comment) ? $text : $text.': '.trim($comment);
    }

    private function event(
        AssignmentStage $stage,
        Assignment $assignment,
        Order $order,
        ?FailureReason $reason,
        \DateTimeImmutable $occurredAt,
    ): ?object {
        return match ($stage) {
            // Принятие назначения отдельного события не имеет: меняется только статус заказа.
            AssignmentStage::Accept => null,
            AssignmentStage::PickUp => new OrderPickedUp(
                $assignment->orderId(),
                $order->trackingCode()->value(),
                $order->senderId(),
                $assignment->id(),
                $assignment->courierId(),
                $occurredAt,
            ),
            AssignmentStage::Deliver => new OrderDelivered(
                $assignment->orderId(),
                $order->trackingCode()->value(),
                $order->senderId(),
                $assignment->id(),
                $assignment->courierId(),
                $occurredAt,
            ),
            AssignmentStage::Fail => new OrderFailed(
                $assignment->orderId(),
                $order->trackingCode()->value(),
                $order->senderId(),
                $assignment->id(),
                $assignment->courierId(),
                null === $reason ? FailureReason::Other->value : $reason->value,
                $occurredAt,
            ),
        };
    }
}
