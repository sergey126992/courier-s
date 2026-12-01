<?php

declare(strict_types=1);

namespace App\Application\Dispatch;

use App\Application\Dispatch\Port\CourierProfileRepository;
use App\Application\Dispatch\Port\CourierShiftRepository;
use App\Application\Shared\Port\Clock;
use App\Domain\Dispatch\Event\ShiftStarted;
use App\Domain\Dispatch\Shift;
use App\Domain\Dispatch\ShiftRules;
use App\Domain\Shared\DomainEventDispatcher;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Открытие смены курьером (FR-DSP-101…103, FR-DSP-105).
 *
 * Смена и событие создания пишутся в одной транзакции; пересечения и повторное
 * открытие отсекает доменное правило.
 */
final readonly class OpenShift
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private CourierShiftRepository $shifts,
        private CourierProfileRepository $profiles,
        private ShiftRules $rules,
        private DomainEventDispatcher $events,
        private Clock $clock,
    ) {
    }

    /**
     * @throws \App\Domain\Dispatch\Exception\CourierShiftAlreadyOpen у курьера есть открытая смена
     * @throws \App\Domain\Dispatch\Exception\CourierShiftOverlap     период пересекается с другой сменой
     * @throws \App\Domain\Dispatch\Exception\CourierProfileMissing   нет профиля курьера
     * @throws \App\Domain\Dispatch\Exception\CourierInactive         профиль деактивирован
     * @throws \App\Domain\Dispatch\Exception\InvalidShiftPeriod      начало смены в будущем
     */
    public function __invoke(string $courierId, ?string $zoneCode, ?\DateTimeImmutable $startedAt = null): Shift
    {
        $now = $this->clock->now();
        $shift = new Shift(
            $this->shifts->nextIdentity(),
            $courierId,
            ($startedAt ?? $now)->setTimezone($now->getTimezone()),
            $zoneCode,
        );

        $this->rules->assertCanOpen(
            $this->profiles->findByUser($courierId),
            $shift,
            $this->shifts->findByCourier($courierId),
            $now,
        );

        return $this->entityManager->wrapInTransaction(function () use ($shift): Shift {
            $this->shifts->save($shift);
            $this->events->dispatch(new ShiftStarted(
                $shift->id(),
                $shift->courierId(),
                $shift->zoneCode(),
                $shift->startedAt(),
            ));

            return $shift;
        });
    }
}
