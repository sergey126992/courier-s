<?php

declare(strict_types=1);

namespace App\Domain\Dispatch;

use App\Domain\Geography\Coordinates;

/**
 * Данные заказа, нужные правилам подбора.
 *
 * Правило сравнивает кандидатов между собой, а контекст задаёт «куда» и «когда»:
 * точку забора, зафиксированный ETA заказа и момент подбора (для часов пик).
 */
final readonly class SelectionContext
{
    public function __construct(
        public Coordinates $pickup,
        public int $orderEtaMinutes,
        public \DateTimeImmutable $requestedAt,
    ) {
    }
}
