<?php

declare(strict_types=1);

namespace App\Application\Dispatch;

use App\Application\Dispatch\Port\AssignmentRepository;
use App\Application\Dispatch\Port\CourierShiftRepository;
use App\Application\Shared\Port\Clock;
use App\Domain\Dispatch\Event\ShiftEnded;
use App\Domain\Dispatch\Exception\CourierShiftNotOpen;
use App\Domain\Dispatch\Shift;
use App\Domain\Dispatch\ShiftRules;
use App\Domain\Shared\DomainEventDispatcher;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Закрытие смены курьером (FR-DSP-104, FR-DSP-106).
 *
 * Смена с активным назначением не закрывается: сначала назначение должно
 * завершиться или быть отменено.
 */
final readonly class CloseShift
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private CourierShiftRepository $shifts,
        private AssignmentRepository $assignments,
        private ShiftRules $rules,
        private DomainEventDispatcher $events,
        private Clock $clock,
    ) {
    }

    /**
     * @throws CourierShiftNotOpen                                     смена уже закрыта
     * @throws \App\Domain\Dispatch\Exception\ShiftHasActiveAssignment у курьера есть активное назначение
     */
    public function __invoke(string $courierId): Shift
    {
        $shift = $this->shifts->findOpenByCourier($courierId) ?? throw CourierShiftNotOpen::forCourier($courierId);

        $this->rules->assertCanClose($shift, $this->assignments->hasActiveByCourier($courierId));

        $closed = $shift->close($this->clock->now());

        return $this->entityManager->wrapInTransaction(function () use ($closed): Shift {
            $this->shifts->save($closed);
            $this->events->dispatch(new ShiftEnded(
                $closed->id(),
                $closed->courierId(),
                $closed->startedAt(),
                $closed->endedAt() ?? $closed->startedAt(),
            ));

            return $closed;
        });
    }
}
