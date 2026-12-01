<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository\Reporting;

use App\Application\Reporting\Port\OrderReportReader;
use App\Domain\Reporting\ReportPeriod;
use Doctrine\DBAL\Connection;

/**
 * Агрегаты отчёта по заказам на DBAL (FR-RPT-122, FR-RPT-161, FR-RPT-171).
 *
 * Ровно два оператора: сводный запрос с оконными функциями и запрос по сменам.
 * Приложение получает одну строку с итогами и массив строк разреза — ни одна
 * сущность не гидратируется, ни одна строка не пересчитывается в PHP.
 *
 * «Вручную» здесь только нормализация типов: деньги приходят как bigint,
 * средние — как numeric, доли — из JSON-агрегата.
 */
final readonly class DoctrineOrderReportReader implements OrderReportReader
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function read(ReportPeriod $period, string $currency): array
    {
        $bounds = [
            'from' => $period->from->format('Y-m-d H:i:s.uP'),
            'to' => $period->to->format('Y-m-d H:i:s.uP'),
        ];

        $row = $this->connection->fetchAssociative(OrderReportSql::TOTALS, $bounds + ['currency' => $currency]);

        if (false === $row) {
            throw new \RuntimeException('Отчёт по заказам вернул пустой результат.');
        }

        /** @var list<array{transport_type: string, orders_created: int, orders_delivered: int, revenue: int, share_percent: float, rank: int}> $byTransport */
        $byTransport = json_decode((string) $row['by_transport'], true, flags: \JSON_THROW_ON_ERROR);

        return [
            'totals' => [
                'orders_created' => (int) $row['orders_created'],
                'orders_cancelled' => (int) $row['orders_cancelled'],
                'orders_delivered' => (int) $row['orders_delivered'],
                'revenue' => (int) $row['revenue'],
                'average_check' => null === $row['average_check'] ? null : (int) $row['average_check'],
                'average_eta_minutes' => null === $row['average_eta_minutes'] ? null : (float) $row['average_eta_minutes'],
                'active_couriers' => (int) $row['active_couriers'],
                'deliveries_per_courier' => null === $row['deliveries_per_courier'] ? null : (float) $row['deliveries_per_courier'],
            ],
            'by_transport' => $byTransport,
            'shift_hours' => (float) $row['shift_hours'],
            'foreign_currency_orders' => (int) $row['foreign_currency_orders'],
        ];
    }
}
