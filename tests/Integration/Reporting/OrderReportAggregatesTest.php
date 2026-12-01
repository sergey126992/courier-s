<?php

declare(strict_types=1);

namespace App\Tests\Integration\Reporting;

use App\Application\Reporting\GetOrderReport;
use App\Domain\Identity\TransportType;
use App\Domain\Reporting\Exception\ReportCurrencyMismatch;
use App\Domain\Reporting\Exception\ReportPeriodTooLong;
use App\Tests\Support\Reporting\ReportDatasetTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Агрегаты отчёта по заказам (FR-RPT-111…137, FR-RPT-161).
 *
 * Числа взяты из набора `ReportDatasetTrait`: в нём есть границы периода,
 * отмена, вручение после периода, заказ до периода и три вида смен.
 */
final class OrderReportAggregatesTest extends KernelTestCase
{
    use ReportDatasetTrait;

    // Совпадают с периодом набора из трейта: ноябрь 2026 целиком.
    private const string FROM = '2026-11-01T00:00:00+03:00';
    private const string TO = '2026-12-01T00:00:00+03:00';

    #[Test]
    public function itAggregatesOrdersRevenueAndCourierLoad(): void
    {
        $this->seedReportDataset();

        $report = $this->report();

        // Создано: заказы 1–5 и 7 (ровно на левой границе). Заказ 6 создан до
        // периода, заказ 8 — ровно на правой границе: он исключается.
        self::assertSame(6, $report->totals->ordersCreated);
        self::assertSame(1, $report->totals->ordersCancelled);
        self::assertSame(4, $report->totals->ordersDelivered);
        self::assertSame(120000, $report->totals->revenue);
        self::assertSame(30000, $report->totals->averageCheck);
        // Среднее ETA по созданным: (30 + 50 + 40 + 60 + 20 + 30) / 6 = 38.33… → 38.3.
        self::assertEqualsWithDelta(38.3, (float) $report->totals->averageEtaMinutes, 0.0001);
        self::assertSame(3, $report->totals->activeCouriers);
        self::assertEqualsWithDelta(1.33, (float) $report->totals->deliveriesPerCourier, 0.0001);
        self::assertSame('RUB', $report->currency);
        self::assertSame(30, $report->period->days);
    }

    #[Test]
    public function itAlwaysReturnsThreeTransportRowsInDomainOrder(): void
    {
        $this->seedReportDataset();

        $rows = $this->report()->byTransport;

        self::assertCount(3, $rows);
        self::assertSame(
            [TransportType::OnFoot, TransportType::Light, TransportType::Car],
            array_map(static fn ($row): TransportType => $row->transportType, $rows),
            'Порядок строк — доменный список видов транспорта (FR-RPT-133)',
        );

        [$onFoot, $light, $car] = $rows;

        self::assertSame(3, $onFoot->ordersCreated);
        self::assertSame(2, $onFoot->ordersDelivered);
        self::assertSame(30000, $onFoot->revenue);
        self::assertEqualsWithDelta(25.0, $onFoot->sharePercent, 0.0001);
        self::assertSame(2, $onFoot->rank);

        // Лёгкий транспорт: один заказ создан в периоде, но вручено два —
        // заказ, созданный до периода, попадает в свой вид транспорта (FR-RPT-121).
        self::assertSame(1, $light->ordersCreated);
        self::assertSame(2, $light->ordersDelivered);
        self::assertSame(90000, $light->revenue);
        self::assertEqualsWithDelta(75.0, $light->sharePercent, 0.0001);
        self::assertSame(1, $light->rank);

        // Автомобиль: вручений в периоде нет — строка остаётся с нулями (FR-RPT-132).
        self::assertSame(2, $car->ordersCreated);
        self::assertSame(0, $car->ordersDelivered);
        self::assertSame(0, $car->revenue);
        self::assertEqualsWithDelta(0.0, $car->sharePercent, 0.0001);
        self::assertSame(3, $car->rank);
    }

    #[Test]
    public function itCountsShiftHoursClippedByPeriod(): void
    {
        $this->seedReportDataset();

        $report = $this->report();

        // Открытая смена 29.11 22:00 → 01.12 00:00 = 26 ч; обычная 3.5 ч;
        // смена через левую границу 3 ч.
        self::assertEqualsWithDelta(32.5, $report->couriers->shiftHours, 0.0001);
        self::assertSame($report->totals->activeCouriers, $report->couriers->activeCouriers);
        self::assertSame($report->totals->deliveriesPerCourier, $report->couriers->deliveriesPerCourier);
    }

    #[Test]
    public function itReturnsZerosAndNullsForEmptyPeriod(): void
    {
        $report = ($this->reportService())('2026-01-01T00:00:00+03:00', '2026-01-08T00:00:00+03:00');

        self::assertSame(0, $report->totals->ordersCreated);
        self::assertSame(0, $report->totals->ordersCancelled);
        self::assertSame(0, $report->totals->ordersDelivered);
        self::assertSame(0, $report->totals->revenue);
        self::assertNull($report->totals->averageCheck);
        self::assertNull($report->totals->averageEtaMinutes);
        self::assertSame(0, $report->totals->activeCouriers);
        self::assertNull($report->totals->deliveriesPerCourier);
        self::assertEqualsWithDelta(0.0, $report->couriers->shiftHours, 0.0001);
        self::assertCount(3, $report->byTransport);

        foreach ($report->byTransport as $row) {
            self::assertSame(0, $row->ordersCreated);
            self::assertSame(0, $row->revenue);
            self::assertEqualsWithDelta(0.0, $row->sharePercent, 0.0001);
        }
    }

    #[Test]
    public function itExecutesAtMostTwoStatements(): void
    {
        $this->seedReportDataset();

        $before = $this->queriesExecuted();
        $this->report();
        $statements = $this->queriesExecuted() - $before;

        // По контракту — не больше двух операторов: сводный запрос с оконными
        // функциями и агрегат по сменам (FR-RPT-161). Фактически смены входят
        // скалярным подзапросом в тот же сводный запрос — один оператор.
        self::assertGreaterThan(0, $statements, 'Счётчик запросов должен видеть сам отчёт');
        self::assertLessThanOrEqual(2, $statements, 'Отчёт обязан укладываться в два SQL-оператора');
    }

    #[Test]
    public function itRejectsCurrencyMismatch(): void
    {
        $this->seedReportDataset();
        // Единственный заказ с чужой валютой: отчёт не строится вовсе.
        $this->reportOrder('a9', 'car', 1000, 10, '2026-11-15T10:00:00+03:00', 'created', null, 'USD');

        $this->expectException(ReportCurrencyMismatch::class);

        $this->report();
    }

    #[Test]
    public function itRejectsTooLongPeriod(): void
    {
        $this->expectException(ReportPeriodTooLong::class);

        ($this->reportService())('2024-01-01T00:00:00+03:00', '2026-12-01T00:00:00+03:00');
    }

    private function report(): \App\Application\Reporting\OrderReport
    {
        return ($this->reportService())(self::FROM, self::TO);
    }

    private function reportService(): GetOrderReport
    {
        $service = self::getContainer()->get(GetOrderReport::class);
        \assert($service instanceof GetOrderReport);

        return $service;
    }

    private function queriesExecuted(): int
    {
        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        \assert($holder instanceof DebugDataHolder);

        $total = 0;

        foreach ($holder->getData() as $queries) {
            $total += \count($queries);
        }

        return $total;
    }
}
