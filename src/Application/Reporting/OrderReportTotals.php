<?php

declare(strict_types=1);

namespace App\Application\Reporting;

/**
 * Сводные показатели отчёта (FR-RPT-111…118).
 *
 * Производные значения (`average_check`, `average_eta_minutes`,
 * `deliveries_per_courier`) — `null`, когда делить не на что: ноль вместо
 * среднего исказил бы картину (FR-RPT-123).
 */
final readonly class OrderReportTotals
{
    public function __construct(
        public int $ordersCreated,
        public int $ordersCancelled,
        public int $ordersDelivered,
        public int $revenue,
        public ?int $averageCheck,
        public ?float $averageEtaMinutes,
        public int $activeCouriers,
        public ?float $deliveriesPerCourier,
    ) {
    }
}
