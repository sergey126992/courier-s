<?php

declare(strict_types=1);

namespace App\Domain\Dispatch;

use App\Domain\Dispatch\Exception\CourierShiftNotOpen;
use App\Domain\Dispatch\Exception\InvalidShiftPeriod;
use App\Domain\Security\Subject\ShiftSubject;

/**
 * Смена курьера: период работы, необязательное ограничение зоной (FR-DSP-101…104).
 *
 * Смена либо открыта (окончания нет), либо закрыта. Пересечения и повторное
 * открытие проверяет `ShiftRules`: сама смена отвечает только за свой период.
 */
final readonly class Shift implements ShiftSubject
{
    private ?string $zoneCode;

    public function __construct(
        private string $id,
        private string $courierId,
        private \DateTimeImmutable $startedAt,
        ?string $zoneCode,
        private ?\DateTimeImmutable $endedAt = null,
    ) {
        if ('' === trim($this->id) || '' === trim($this->courierId)) {
            throw new \InvalidArgumentException('Смена требует идентификаторов курьера и самой смены.');
        }

        $zone = null === $zoneCode ? '' : mb_strtolower(trim($zoneCode));
        $this->zoneCode = '' === $zone ? null : $zone;

        if (null !== $this->endedAt && $this->endedAt <= $this->startedAt) {
            throw InvalidShiftPeriod::becauseEndNotAfterStart($this->startedAt, $this->endedAt);
        }
    }

    public function id(): string
    {
        return $this->id;
    }

    public function courierId(): string
    {
        return $this->courierId;
    }

    public function startedAt(): \DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function endedAt(): ?\DateTimeImmutable
    {
        return $this->endedAt;
    }

    /**
     * Зона смены: null — курьер работает по всем зонам.
     */
    public function zoneCode(): ?string
    {
        return $this->zoneCode;
    }

    public function isOpen(): bool
    {
        return null === $this->endedAt;
    }

    /**
     * Пересекается ли период смены с другой сменой (FR-DSP-103).
     */
    public function overlaps(self $other): bool
    {
        // Открытая смена длится до бесконечности, закрытая — до своего окончания.
        // Касание границ пересечением не считается: смены идут встык.
        $otherEnd = $other->endedAt;
        $thisEnd = $this->endedAt;

        $thisStartsBeforeOtherEnds = null === $otherEnd || $this->startedAt < $otherEnd;
        $otherStartsBeforeThisEnds = null === $thisEnd || $other->startedAt < $thisEnd;

        return $thisStartsBeforeOtherEnds && $otherStartsBeforeThisEnds;
    }

    /**
     * Закрывает смену: время окончания обязано быть позже начала (FR-DSP-104).
     *
     * @throws CourierShiftNotOpen смена уже закрыта
     * @throws InvalidShiftPeriod  время окончания не позже начала
     */
    public function close(\DateTimeImmutable $at): self
    {
        if (!$this->isOpen()) {
            throw CourierShiftNotOpen::forShift($this->id);
        }

        if ($at <= $this->startedAt) {
            throw InvalidShiftPeriod::becauseEndNotAfterStart($this->startedAt, $at);
        }

        return new self($this->id, $this->courierId, $this->startedAt, $this->zoneCode, $at);
    }
}
