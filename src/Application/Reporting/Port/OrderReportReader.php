<?php

declare(strict_types=1);

namespace App\Application\Reporting\Port;

use App\Domain\Reporting\ReportPeriod;

/**
 * Чтение агрегатов отчёта по заказам.
 *
 * Порт отдаёт готовые числа: агрегирование целиком выполняется в SQL, поэтому
 * объём прочитанных приложением строк не зависит от числа заказов
 * (FR-RPT-122, FR-RPT-161, FR-RPT-162).
 */
interface OrderReportReader
{
    /**
     * @param string $currency валюта отчёта из конфигурации
     *
     * @return array{
     *     totals: array{
     *         orders_created: int,
     *         orders_cancelled: int,
     *         orders_delivered: int,
     *         revenue: int,
     *         average_check: int|null,
     *         average_eta_minutes: float|null,
     *         active_couriers: int,
     *         deliveries_per_courier: float|null
     *     },
     *     by_transport: list<array{
     *         transport_type: string,
     *         orders_created: int,
     *         orders_delivered: int,
     *         revenue: int,
     *         share_percent: float,
     *         rank: int
     *     }>,
     *     shift_hours: float,
     *     foreign_currency_orders: int
     * }
     */
    public function read(ReportPeriod $period, string $currency): array;
}
