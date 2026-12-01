<?php

declare(strict_types=1);

namespace App\Tests\Performance;

use App\Infrastructure\Persistence\Doctrine\Repository\Reporting\OrderReportSql;
use App\Tests\Support\Reporting\ReportDatasetTrait;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * План выполнения отчёта на большом наборе (пункт 29 плана).
 *
 * Набор создаётся одним `INSERT … generate_series` внутри транзакции теста:
 * после прогона строки откатываются, база остаётся чистой. Проверяется не
 * только время, но и форма плана: появление последовательного сканирования
 * `orders` означает, что индексы отчёта перестали работать.
 *
 * Запуск отдельно от обычного прогона:
 * `php vendor/bin/phpunit tests/Performance/OrderReportPlanTest.php`.
 */
#[Group('performance')]
final class OrderReportPlanTest extends KernelTestCase
{
    use ReportDatasetTrait;

    private const int ORDERS = 20000;

    #[Test]
    public function itKeepsIndexScansForNarrowPeriod(): void
    {
        self::bootKernel();
        $connection = $this->reportConnection();

        $this->seedLargeDataset($connection);

        $sql = OrderReportSql::TOTALS;
        $plan = $this->explain($connection, $sql, [
            'from' => '2026-01-05T00:00:00+03:00',
            'to' => '2026-01-06T00:00:00+03:00',
            'currency' => 'RUB',
        ]);

        self::assertStringNotContainsString(
            'Seq Scan on orders',
            $plan,
            'Отчёт не должен последовательно читать таблицу заказов: см. docs/performance',
        );

        $elapsed = $this->executionTime($plan);

        self::assertLessThan(
            1500.0,
            $elapsed,
            \sprintf('Отчёт по узкому периоду обязан укладываться в 1.5 с, план: %s', $plan),
        );
    }

    /**
     * Набор: заказы равномерно за 20 суток, часть вручена, часть отменена.
     *
     * Данные генерируются в базе: приложение не читает их, как и в реальном
     * отчёте (FR-RPT-162).
     */
    private function seedLargeDataset(Connection $connection): void
    {
        $connection->executeStatement(
            "INSERT INTO users (id, email, password, name, role, email_verified_at, token_version, created_at, updated_at)
             VALUES ('c0000000-0000-4000-8000-000000000001', 'plan-sender@example.com', 'x', 'Plan Sender', 'sender', NOW(), 0, NOW(), NOW()),
                    ('c0000000-0000-4000-8000-000000000002', 'plan-courier@example.com', 'x', 'Plan Courier', 'courier', NOW(), 0, NOW(), NOW())
             ON CONFLICT (id) DO NOTHING",
        );
        $connection->executeStatement(
            "INSERT INTO zones (id, code, name, boundary, base_fee_amount, currency, is_active, created_at, updated_at)
             VALUES ('c0000000-0000-4000-8000-000000000003', 'plan-zone', 'Plan zone', '{\"type\":\"Polygon\",\"coordinates\":[]}'::jsonb, 0, 'RUB', true, NOW(), NOW())
             ON CONFLICT (id) DO NOTHING",
        );

        $connection->executeStatement(
            "INSERT INTO orders (id, number, tracking_code, status, transport_type, light_transport_kind,
                                 pickup_address, dropoff_address, parcel, price_amount, price_currency, price_breakdown,
                                 distance_km, eta_minutes, requested_at, created_at, updated_at, cancelled_at, version,
                                 sender_id, zone_id)
             SELECT gen_random_uuid(),
                    'P' || lpad(g::text, 9, '0'),
                    'plan-' || g,
                    CASE WHEN g % 7 = 0 THEN 'cancelled' WHEN g % 3 = 0 THEN 'delivered' ELSE 'created' END,
                    (ARRAY['on_foot','light','car'])[1 + (g % 3)],
                    NULL,
                    '{\"district\":\"A\",\"street\":\"B\",\"house\":\"1\",\"latitude\":55.75,\"longitude\":37.6}'::jsonb,
                    '{\"district\":\"A\",\"street\":\"B\",\"house\":\"2\",\"latitude\":55.76,\"longitude\":37.62}'::jsonb,
                    '{\"weight_grams\":1000,\"dimensions\":{\"length\":10,\"width\":10,\"height\":10}}'::jsonb,
                    10000 + (g % 500) * 100,
                    'RUB',
                    '[]'::jsonb,
                    5.5,
                    30 + (g % 40),
                    timestamptz '2026-01-01 00:00:00+03' + (g || ' minutes')::interval,
                    timestamptz '2026-01-01 00:00:00+03' + (g || ' minutes')::interval,
                    timestamptz '2026-01-01 00:00:00+03' + (g || ' minutes')::interval,
                    CASE WHEN g % 7 = 0 THEN timestamptz '2026-01-01 00:00:00+03' + ((g + 5) || ' minutes')::interval END,
                    1,
                    'c0000000-0000-4000-8000-000000000001',
                    'c0000000-0000-4000-8000-000000000003'
             FROM generate_series(1, :orders) g",
            ['orders' => self::ORDERS],
        );

        $connection->executeStatement(
            "INSERT INTO order_status_history (id, from_status, to_status, reason, occurred_at, order_id, author_id)
             SELECT gen_random_uuid(), 'picked_up', 'delivered', NULL, o.requested_at + interval '40 minutes', o.id,
                    'c0000000-0000-4000-8000-000000000002'
             FROM orders o WHERE o.status = 'delivered'",
        );
        $connection->executeStatement(
            "INSERT INTO assignments (id, status, strategy, distance_to_pickup_km, assigned_at, created_at, updated_at, order_id, courier_id)
             SELECT gen_random_uuid(), 'delivered', 'nearest', 1.5, o.requested_at + interval '10 minutes',
                    o.requested_at + interval '10 minutes', o.requested_at + interval '40 minutes', o.id,
                    'c0000000-0000-4000-8000-000000000002'
             FROM orders o WHERE o.status = 'delivered'",
        );

        $connection->executeStatement('ANALYZE orders');
        $connection->executeStatement('ANALYZE order_status_history');
        $connection->executeStatement('ANALYZE assignments');
    }

    /**
     * @param array<string, string> $parameters
     */
    private function explain(Connection $connection, string $sql, array $parameters): string
    {
        $row = $connection->fetchOne(
            'EXPLAIN (ANALYZE, BUFFERS, FORMAT JSON) '.$sql,
            $parameters,
        );

        return (string) $row;
    }

    private function executionTime(string $plan): float
    {
        /** @var list<array{Execution Time: float}> $decoded */
        $decoded = json_decode($plan, true, flags: \JSON_THROW_ON_ERROR);

        return (float) $decoded[0]['Execution Time'];
    }
}
