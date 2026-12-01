<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Response\Report;

use App\Application\Reporting\OrderReport;

/**
 * Тело успешного ответа отчёта (ЧТЗ 8.3).
 *
 * Числа уже округлены сервером: клиент ничего не пересчитывает и не
 * переформатирует, кроме показа валюты.
 */
final readonly class OrderReportResponse
{
    /**
     * @return array<string, mixed>
     */
    public static function of(OrderReport $report): array
    {
        return [
            'period' => [
                'from' => $report->period->from->format(\DATE_ATOM),
                'to' => $report->period->to->format(\DATE_ATOM),
                'days' => $report->period->days,
            ],
            'currency' => $report->currency,
            'totals' => [
                'orders_created' => $report->totals->ordersCreated,
                'orders_cancelled' => $report->totals->ordersCancelled,
                'orders_delivered' => $report->totals->ordersDelivered,
                'revenue' => $report->totals->revenue,
                'average_check' => $report->totals->averageCheck,
                'average_eta_minutes' => $report->totals->averageEtaMinutes,
                'active_couriers' => $report->totals->activeCouriers,
                'deliveries_per_courier' => $report->totals->deliveriesPerCourier,
            ],
            'by_transport' => array_map(
                static fn (\App\Application\Reporting\TransportShare $row): array => [
                    'transport_type' => $row->transportType->value,
                    'orders_created' => $row->ordersCreated,
                    'orders_delivered' => $row->ordersDelivered,
                    'revenue' => $row->revenue,
                    'share_percent' => $row->sharePercent,
                    'rank' => $row->rank,
                ],
                $report->byTransport,
            ),
            'couriers' => [
                'active_couriers' => $report->couriers->activeCouriers,
                'deliveries_per_courier' => $report->couriers->deliveriesPerCourier,
                'shift_hours' => $report->couriers->shiftHours,
            ],
        ];
    }
}
