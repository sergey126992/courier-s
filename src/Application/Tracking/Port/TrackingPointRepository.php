<?php

declare(strict_types=1);

namespace App\Application\Tracking\Port;

use App\Domain\Tracking\TrackingPoint;

/**
 * Порт ленты геоточек: только добавление (FR-TRK-102).
 *
 * Ни изменения, ни удаления в контракте нет — «переписать» точку невозможно
 * даже случайно.
 */
interface TrackingPointRepository
{
    public function append(string $assignmentId, string $orderId, string $courierId, TrackingPoint $point): void;

    /**
     * Последняя точка назначения: нужна для проверки порядка (FR-TRK-105).
     */
    public function lastForAssignment(string $assignmentId): ?TrackingPoint;

    public function countForAssignment(string $assignmentId): int;
}
