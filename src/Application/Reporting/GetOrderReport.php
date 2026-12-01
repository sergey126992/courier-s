<?php

declare(strict_types=1);

namespace App\Application\Reporting;

use App\Application\Reporting\Port\OrderReportReader;
use App\Application\Shared\Port\Clock;
use App\Domain\Identity\TransportType;
use App\Domain\Reporting\Exception\ReportCurrencyMismatch;
use App\Domain\Reporting\ReportPeriod;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Сценарий построения отчёта по заказам (FR-RPT-101…199).
 *
 * Один сценарий обслуживает и HTTP-запрос, и фоновое сообщение: правила
 * периода и валюты не могут разойтись между двумя путями.
 */
final readonly class GetOrderReport
{
    public function __construct(
        private OrderReportReader $reader,
        private Clock $clock,
        #[Autowire('%courier.timezone%')]
        private string $timezone,
        #[Autowire('%courier.reporting.currency%')]
        private string $currency,
        #[Autowire('%courier.reporting.max_period_days%')]
        private int $maxPeriodDays,
    ) {
    }

    public function __invoke(?string $from, ?string $to): OrderReport
    {
        $period = ReportPeriod::resolve(
            $from,
            $to,
            $this->clock->now(),
            new \DateTimeZone($this->timezone),
            $this->maxPeriodDays,
        );

        $data = $this->reader->read($period, $this->currency);

        if ($data['foreign_currency_orders'] > 0) {
            throw ReportCurrencyMismatch::make($this->currency);
        }

        $totals = new OrderReportTotals(
            $data['totals']['orders_created'],
            $data['totals']['orders_cancelled'],
            $data['totals']['orders_delivered'],
            $data['totals']['revenue'],
            $data['totals']['average_check'],
            $data['totals']['average_eta_minutes'],
            $data['totals']['active_couriers'],
            $data['totals']['deliveries_per_courier'],
        );

        return new OrderReport(
            $period,
            $this->currency,
            $totals,
            $this->shares($data['by_transport']),
            new CourierLoad(
                $totals->activeCouriers,
                $totals->deliveriesPerCourier,
                $data['shift_hours'],
            ),
        );
    }

    /**
     * Порядок строк — доменный список видов транспорта, а не данные
     * (FR-RPT-133, FR-RPT-137).
     *
     * @param list<array{transport_type: string, orders_created: int, orders_delivered: int, revenue: int, share_percent: float, rank: int}> $rows
     *
     * @return list<TransportShare>
     */
    private function shares(array $rows): array
    {
        $byType = [];

        foreach ($rows as $row) {
            $byType[$row['transport_type']] = $row;
        }

        $shares = [];

        foreach (TransportType::cases() as $type) {
            $row = $byType[$type->value] ?? null;

            $shares[] = new TransportShare(
                $type,
                $row['orders_created'] ?? 0,
                $row['orders_delivered'] ?? 0,
                $row['revenue'] ?? 0,
                $row['share_percent'] ?? 0.0,
                $row['rank'] ?? 0,
            );
        }

        return $shares;
    }
}
