<?php

declare(strict_types=1);

namespace App\Domain\Dispatch;

use App\Domain\Security\Subject\AssignmentSubject;

/**
 * Попытка назначения курьера на заказ.
 *
 * Строка назначения — это одна попытка: при переназначении создаётся новая
 * строка, прежняя остаётся в истории и не перезаписывается (FR-DSP-138).
 */
final readonly class Assignment implements AssignmentSubject
{
    public function __construct(
        private string $id,
        private string $orderId,
        private string $courierId,
        private AssignmentStatus $status,
        private string $strategy,
        private ?float $distanceToPickupKm,
        private \DateTimeImmutable $assignedAt,
    ) {
        if ('' === trim($this->id) || '' === trim($this->orderId) || '' === trim($this->courierId)) {
            throw new \InvalidArgumentException('Назначение требует идентификаторов заказа, курьера и самой попытки.');
        }

        if ('' === trim($this->strategy)) {
            throw new \InvalidArgumentException('Назначение обязано хранить применённое правило подбора.');
        }
    }

    public function id(): string
    {
        return $this->id;
    }

    public function orderId(): string
    {
        return $this->orderId;
    }

    public function courierId(): string
    {
        return $this->courierId;
    }

    public function status(): AssignmentStatus
    {
        return $this->status;
    }

    /**
     * Правило подбора, которым выбран курьер: «вручную» для явного указания.
     */
    public function strategy(): string
    {
        return $this->strategy;
    }

    /**
     * Расстояние от курьера до точки забора на момент назначения, если позиция известна.
     */
    public function distanceToPickupKm(): ?float
    {
        return $this->distanceToPickupKm;
    }

    public function assignedAt(): \DateTimeImmutable
    {
        return $this->assignedAt;
    }

    public function isActive(): bool
    {
        return $this->status->isActive();
    }
}
