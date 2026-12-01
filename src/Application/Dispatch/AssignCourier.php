<?php

declare(strict_types=1);

namespace App\Application\Dispatch;

use App\Application\Dispatch\Port\AssignmentRepository;
use App\Application\Order\Port\OrderRepository;
use App\Application\Order\Port\OrderStatusTransitions;
use App\Application\Shared\Port\Clock;
use App\Domain\Dispatch\Assignment;
use App\Domain\Dispatch\AssignmentStatus;
use App\Domain\Dispatch\CandidateRejectionReason;
use App\Domain\Dispatch\CandidateSelection;
use App\Domain\Dispatch\CourierCandidate;
use App\Domain\Dispatch\Event\CourierAssigned;
use App\Domain\Dispatch\Exception\CourierNotAvailable;
use App\Domain\Dispatch\Exception\CourierTransportMismatch;
use App\Domain\Dispatch\Exception\CourierZoneMismatch;
use App\Domain\Dispatch\Exception\NoCourierAvailable;
use App\Domain\Order\Exception\OrderStatusTransitionNotAllowed;
use App\Domain\Order\Order;
use App\Domain\Order\OrderStatus;
use App\Domain\Shared\DomainEventDispatcher;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Назначение курьера на заказ (FR-DSP-131…137).
 *
 * Одна транзакция: назначение, смена статуса заказа через Workflow, история
 * и событие. Курьер выбирается под пессимистичной блокировкой строки: два
 * диспетчера одновременно не назначат одного и того же курьера, второй
 * получит 409, а лишнего назначения не появится (ADR-0003).
 */
final readonly class AssignCourier
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private OrderRepository $orders,
        private AssignmentRepository $assignments,
        private OrderStatusTransitions $transitions,
        private FindCouriers $findCouriers,
        private DomainEventDispatcher $events,
        private Clock $clock,
    ) {
    }

    /**
     * @throws NoCourierAvailable              подходящих курьеров нет
     * @throws CourierNotAvailable             выбранный курьер недоступен
     * @throws CourierTransportMismatch        транспорт курьера не тот
     * @throws CourierZoneMismatch             смена курьера ограничена другой зоной
     * @throws OrderStatusTransitionNotAllowed заказ не в статусе «создан»
     */
    public function __invoke(AssignCourierCommand $command): Assignment
    {
        $order = $this->orders->get($command->orderId);

        if (OrderStatus::Created !== $order->status()) {
            throw OrderStatusTransitionNotAllowed::make($order->status(), OrderStatus::Assigned);
        }

        return $this->entityManager->wrapInTransaction(function () use ($order, $command): Assignment {
            $selection = ($this->findCouriers)($order, $command->strategy);
            $candidate = $this->choose($selection, $command->courierId, $order);

            // Блокировка строки курьера до конца транзакции: состояние
            // «свободен» проверяется уже под блокировкой.
            $this->assignments->lockCourier($candidate->courierId());

            if ($this->assignments->hasActiveByCourier($candidate->courierId())) {
                throw CourierNotAvailable::forCourier($candidate->courierId(), CandidateRejectionReason::Busy->describe());
            }

            $now = $this->clock->now();
            $assignment = new Assignment(
                $this->assignments->nextIdentity(),
                $order->id(),
                $candidate->courierId(),
                AssignmentStatus::Assigned,
                $selection->strategy,
                $candidate->distanceToPickupKm,
                $now,
            );

            $this->assignments->save($assignment);
            $this->transitions->apply($order->id(), OrderStatus::Assigned, $command->author, $command->reason);
            $this->events->dispatch(new CourierAssigned(
                $assignment->id(),
                $order->id(),
                $order->trackingCode()->value(),
                $order->senderId(),
                $candidate->courierId(),
                $selection->strategy,
                $now,
            ));

            return $assignment;
        });
    }

    /**
     * Явно указанный курьер проходит те же проверки, что и подобранный.
     */
    private function choose(CandidateSelection $selection, ?string $courierId, Order $order): CourierCandidate
    {
        if (null === $courierId) {
            return $selection->candidates[0] ?? throw NoCourierAvailable::forOrder($order->id());
        }

        $candidate = $selection->find($courierId);

        if (null !== $candidate) {
            return $candidate;
        }

        $rejection = $selection->rejectionOf($courierId);

        if (null === $rejection) {
            throw CourierNotAvailable::forCourier($courierId, CandidateRejectionReason::NoProfile->describe());
        }

        throw match ($rejection->reason) {
            CandidateRejectionReason::TransportMismatch => CourierTransportMismatch::forCourier(
                $order->transport()->value,
                $rejection->detail ?? 'unknown',
            ),
            CandidateRejectionReason::ZoneMismatch => CourierZoneMismatch::because(
                $order->zoneCode(),
                $rejection->detail ?? 'unknown',
            ),
            default => CourierNotAvailable::forCourier($courierId, $rejection->reason->describe()),
        };
    }
}
