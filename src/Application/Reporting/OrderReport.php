<?php

declare(strict_types=1);

namespace App\Application\Reporting;

use App\Domain\Reporting\ReportPeriod;

/**
 * Готовый отчёт по заказам (ЧТЗ 8.3).
 *
 * Read-модель: только числа и подписи, никаких сущностей — отчёт читается
 * сразу в том виде, в котором уходит клиенту.
 */
final readonly class OrderReport
{
    /**
     * @param list<TransportShare> $byTransport
     */
    public function __construct(
        public ReportPeriod $period,
        public string $currency,
        public OrderReportTotals $totals,
        public array $byTransport,
        public CourierLoad $couriers,
    ) {
    }
}
