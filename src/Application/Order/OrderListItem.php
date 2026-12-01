<?php

declare(strict_types=1);

namespace App\Application\Order;

use App\Domain\Order\OrderStatus;

/**
 * Краткая форма заказа для списка (ЧТЗ 8.3).
 *
 * Read-модель собирается одним запросом: сущности хранения в список
 * не гидратируются, поэтому N+1 здесь невозможен по построению.
 */
final readonly class OrderListItem
{
    public function __construct(
        public string $id,
        public string $number,
        public string $trackingCode,
        public OrderStatus $status,
        public string $transport,
        public ?string $lightTransportKind,
        public float $distanceKm,
        public int $etaMinutes,
        public int $priceAmount,
        public string $priceCurrency,
        public \DateTimeImmutable $createdAt,
    ) {
    }
}
