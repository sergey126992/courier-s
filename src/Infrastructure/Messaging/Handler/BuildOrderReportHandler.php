<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging\Handler;

use App\Application\Messaging\Message\BuildOrderReport;
use App\Application\Reporting\GetOrderReport;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Фоновый расчёт отчёта (пункт 28 плана).
 *
 * Считает тот же отчёт, что и HTTP-запрос, но без ожидания клиента; итог
 * попадает в структурный лог с номером отчёта — выгрузку в файл добавит
 * этап отчётов с хранением.
 */
#[AsMessageHandler]
final readonly class BuildOrderReportHandler
{
    public function __construct(
        private GetOrderReport $report,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(BuildOrderReport $message): void
    {
        $report = ($this->report)($message->from, $message->to);

        $this->logger->info('Order report built', [
            'report_id' => $message->reportId,
            'requested_by' => $message->requestedBy,
            'period_from' => $report->period->from->format(\DATE_ATOM),
            'period_to' => $report->period->to->format(\DATE_ATOM),
            'orders_created' => $report->totals->ordersCreated,
            'orders_delivered' => $report->totals->ordersDelivered,
            'revenue' => $report->totals->revenue,
            'currency' => $report->currency,
        ]);
    }
}
