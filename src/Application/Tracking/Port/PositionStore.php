<?php

declare(strict_types=1);

namespace App\Application\Tracking\Port;

use App\Domain\Tracking\Position;

/**
 * Порт последних позиций: одна строка на назначение и одна на курьера (FR-TRK-111, FR-TRK-116).
 *
 * Обновление — вставка с заменой по ключу, поэтому число строк не растёт.
 */
interface PositionStore
{
    public function upsertForAssignment(string $assignmentId, string $orderId, string $courierId, Position $position): void;

    public function upsertForCourier(string $courierId, Position $position): void;

    public function forAssignment(string $assignmentId): ?Position;

    public function forCourier(string $courierId): ?Position;

    /**
     * Последняя позиция по заказу: берётся из последнего назначения заказа.
     */
    public function forOrder(string $orderId): ?Position;
}
