<?php

declare(strict_types=1);

namespace App\Domain\Dispatch;

use App\Domain\Dispatch\Exception\CourierInactive;
use App\Domain\Dispatch\Exception\CourierProfileMissing;
use App\Domain\Dispatch\Exception\CourierShiftAlreadyOpen;
use App\Domain\Dispatch\Exception\CourierShiftNotOpen;
use App\Domain\Dispatch\Exception\CourierShiftOverlap;
use App\Domain\Dispatch\Exception\InvalidShiftPeriod;
use App\Domain\Dispatch\Exception\ShiftHasActiveAssignment;

/**
 * Правила смен курьера (FR-DSP-102…106).
 *
 * Правила собраны в одном месте и не зависят от хранилища: сценарий передаёт
 * профиль, существующие смены и признак активного назначения.
 */
final readonly class ShiftRules
{
    /**
     * Проверяет, что курьер может начать новую смену.
     *
     * @param list<Shift> $existing смены курьера
     *
     * @throws CourierProfileMissing   у курьера нет профиля
     * @throws CourierInactive         профиль курьера деактивирован
     * @throws InvalidShiftPeriod      начало смены в будущем
     * @throws CourierShiftAlreadyOpen у курьера уже есть открытая смена
     * @throws CourierShiftOverlap     период пересекается с существующей сменой
     */
    public function assertCanOpen(
        ?CourierProfile $profile,
        Shift $candidate,
        array $existing,
        \DateTimeImmutable $now,
    ): void {
        if (null === $profile) {
            throw CourierProfileMissing::create();
        }

        if (!$profile->isActive()) {
            throw CourierInactive::forCourier($profile->courierId());
        }

        if ($candidate->startedAt() > $now) {
            throw InvalidShiftPeriod::becauseStartInFuture($candidate->startedAt(), $now);
        }

        foreach ($existing as $shift) {
            if ($shift->isOpen()) {
                throw CourierShiftAlreadyOpen::forCourier($candidate->courierId());
            }

            if ($shift->overlaps($candidate)) {
                throw CourierShiftOverlap::because($candidate->startedAt(), $shift->startedAt());
            }
        }
    }

    /**
     * Проверяет, что смену можно закрыть.
     *
     * @throws CourierShiftNotOpen      смена уже закрыта
     * @throws ShiftHasActiveAssignment у курьера есть активное назначение
     */
    public function assertCanClose(Shift $shift, bool $hasActiveAssignment): void
    {
        if (!$shift->isOpen()) {
            throw CourierShiftNotOpen::forShift($shift->id());
        }

        if ($hasActiveAssignment) {
            throw ShiftHasActiveAssignment::forShift($shift->id());
        }
    }
}
