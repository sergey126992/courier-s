<?php

declare(strict_types=1);

namespace App\Application\Tracking;

use App\Domain\Order\OrderStatus;
use App\Domain\Tracking\Position;

/**
 * Трекинг заказа для владельца и диспетчера (FR-TRK-121…125).
 *
 * Зафиксированный ETA не переписывается: пересчитанный остаток едет отдельным
 * полем вместе с источником (`computed` или `planned`).
 */
final readonly class OrderTrackingView
{
    /**
     * @param list<TrackingPointView> $points
     */
    public function __construct(
        public string $orderNumber,
        public OrderStatus $status,
        public int $etaMinutes,
        public \DateTimeImmutable $etaAt,
        public ?int $remainingEtaMinutes,
        public string $etaSource,
        public ?Position $lastPosition,
        public array $points,
        public bool $hasMore,
        public ?string $nextCursor,
    ) {
    }
}
