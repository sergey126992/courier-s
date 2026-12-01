<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository\Reporting;

/**
 * Текст сводного запроса отчёта.
 *
 * Вынесен в константу, чтобы замеры планов (пункт 29) объясняли ровно тот
 * запрос, который выполняет приложение, а не его пересказ.
 */
final class OrderReportSql
{
    public const string TOTALS = <<<'SQL'
        WITH p AS (
            SELECT CAST(:from AS timestamptz) AS period_from, CAST(:to AS timestamptz) AS period_to
        ),
        created AS (
            SELECT o.id, o.transport_type, o.price_amount, o.price_currency, o.eta_minutes
            FROM orders o, p
            WHERE o.requested_at >= p.period_from AND o.requested_at < p.period_to
        ),
        cancelled AS (
            SELECT o.id, o.price_currency
            FROM orders o, p
            WHERE o.cancelled_at >= p.period_from AND o.cancelled_at < p.period_to
        ),
        delivered AS (
            -- Драйвер — частичный индекс по времени вручения: из истории
            -- берутся только записи периода, заказы подтягиваются по ключу.
            -- Обратный порядок заставлял бы читать все вручения.
            SELECT DISTINCT o.id, o.transport_type, o.price_amount, o.price_currency
            FROM order_status_history h
            JOIN orders o ON o.id = h.order_id
            CROSS JOIN p
            WHERE h.to_status = 'delivered'
              AND h.occurred_at >= p.period_from
              AND h.occurred_at < p.period_to
              AND EXISTS (
                  SELECT 1 FROM assignments a
                  WHERE a.order_id = o.id AND a.status = 'delivered'
              )
        ),
        active_couriers AS (
            SELECT count(DISTINCT a.courier_id) AS couriers
            FROM assignments a
            JOIN delivered d ON d.id = a.order_id
            WHERE a.status = 'delivered'
        ),
        currencies AS (
            SELECT count(*) FILTER (WHERE currency <> :currency) AS foreign_orders
            FROM (
                SELECT price_currency AS currency FROM created
                UNION ALL SELECT price_currency FROM cancelled
                UNION ALL SELECT price_currency FROM delivered
            ) all_currencies
        ),
        totals AS (
            SELECT
                (SELECT count(*) FROM created) AS orders_created,
                (SELECT count(*) FROM cancelled) AS orders_cancelled,
                (SELECT count(*) FROM delivered) AS orders_delivered,
                (SELECT coalesce(sum(price_amount), 0) FROM delivered) AS revenue,
                (SELECT round(avg(eta_minutes)::numeric, 1) FROM created) AS average_eta_minutes,
                (SELECT couriers FROM active_couriers) AS active_couriers,
                (SELECT foreign_orders FROM currencies) AS foreign_currency_orders
        ),
        transport_types (transport_type, position) AS (
            VALUES ('on_foot', 1), ('light', 2), ('car', 3)
        ),
        by_transport AS (
            SELECT tt.transport_type,
                   tt.position,
                   (SELECT count(*) FROM created c WHERE c.transport_type = tt.transport_type) AS orders_created,
                   (SELECT count(*) FROM delivered d WHERE d.transport_type = tt.transport_type) AS orders_delivered,
                   (SELECT coalesce(sum(d.price_amount), 0) FROM delivered d WHERE d.transport_type = tt.transport_type) AS revenue
            FROM transport_types tt
        ),
        ranked AS (
            SELECT bt.*,
                   sum(bt.revenue) OVER () AS total_revenue,
                   rank() OVER (ORDER BY bt.revenue DESC) AS rank
            FROM by_transport bt
        ),
        shifts AS (
            SELECT coalesce(
                       sum(
                           extract(epoch FROM (
                               least(coalesce(s.ended_at, p.period_to), p.period_to)
                               - greatest(s.started_at, p.period_from)
                           ))
                       ),
                       0
                   ) / 3600.0 AS shift_hours
            FROM courier_shifts s, p
            WHERE s.started_at < p.period_to
              AND coalesce(s.ended_at, p.period_to) > p.period_from
        )
        SELECT
            t.orders_created,
            t.orders_cancelled,
            t.orders_delivered,
            t.revenue,
            CASE WHEN t.orders_delivered = 0 THEN NULL
                 ELSE round(t.revenue::numeric / t.orders_delivered) END AS average_check,
            t.average_eta_minutes,
            t.active_couriers,
            CASE WHEN t.active_couriers = 0 THEN NULL
                 ELSE round(t.orders_delivered::numeric / t.active_couriers, 2) END AS deliveries_per_courier,
            t.foreign_currency_orders,
            round((SELECT shift_hours FROM shifts)::numeric, 1) AS shift_hours,
            (SELECT coalesce(
                        json_agg(
                            json_build_object(
                                'transport_type', r.transport_type,
                                'orders_created', r.orders_created,
                                'orders_delivered', r.orders_delivered,
                                'revenue', r.revenue,
                                'share_percent', CASE WHEN r.total_revenue = 0 THEN 0.0
                                                      ELSE round(r.revenue * 100.0 / r.total_revenue, 2) END,
                                'rank', r.rank
                            ) ORDER BY r.position
                        ),
                        '[]'::json
                    )
             FROM ranked r) AS by_transport
        FROM totals t
        SQL;

    private function __construct()
    {
    }
}
