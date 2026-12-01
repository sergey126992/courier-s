<?php

declare(strict_types=1);

namespace App\Application\Tracking;

use App\Domain\Order\OrderStatus;

/**
 * Публичный ответ трекинга: строго ограниченный состав (FR-TRK-134).
 *
 * Ни адреса, ни координат, ни имени курьера, ни цены — только статус, срок и
 * район доставки. Одна модель отдаётся и JSON'ом, и HTML-страницей.
 */
final readonly class PublicTrackingView
{
    public function __construct(
        public OrderStatus $status,
        public string $statusLabel,
        public ?int $etaMinutes,
        public ?\DateTimeImmutable $etaAt,
        public string $district,
        public \DateTimeImmutable $updatedAt,
    ) {
    }
}
