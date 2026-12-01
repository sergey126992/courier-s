<?php

declare(strict_types=1);

namespace App\Application\Dispatch\Port;

use App\Domain\Dispatch\Assignment;

/**
 * Порт попыток назначения.
 *
 * Отдельный метод блокировки строки курьера нужен для пессимистичной блокировки:
 * два диспетчера не должны выбрать одного и того же курьера (FR-DSP-137).
 */
interface AssignmentRepository
{
    public function nextIdentity(): string;

    public function findById(string $id): ?Assignment;

    public function findActiveByOrder(string $orderId): ?Assignment;

    public function hasActiveByCourier(string $courierId): bool;

    /**
     * Блокирует строку курьера до конца транзакции.
     */
    public function lockCourier(string $courierId): void;

    public function save(Assignment $assignment): void;
}
