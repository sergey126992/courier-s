<?php

declare(strict_types=1);

namespace App\Application\Tracking\Port;

/**
 * Инвалидация кэша последней позиции (FR-TRK-116).
 *
 * Кэш помечен тегами заказа, курьера и назначения: новая точка сбрасывает
 * ровно связанные записи, а не весь пул.
 */
interface PositionCacheInvalidator
{
    public function invalidate(string $orderId, string $courierId, string $assignmentId): void;

    public function invalidateCourier(string $courierId): void;
}
