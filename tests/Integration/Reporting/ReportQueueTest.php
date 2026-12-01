<?php

declare(strict_types=1);

namespace App\Tests\Integration\Reporting;

use App\Application\Messaging\Message\BuildOrderReport;
use App\Domain\Reporting\Exception\ReportPeriodTooLong;
use App\Infrastructure\Messaging\Handler\BuildOrderReportHandler;
use App\Tests\Support\Reporting\ReportDatasetTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\Sender\SendersLocatorInterface;

/**
 * Фоновая версия отчёта (пункт 28 плана).
 *
 * Тяжёлый расчёт уходит в очередь, а обработчик считает тот же отчёт, что и
 * HTTP-запрос: расхождение между путями было бы дефектом.
 */
final class ReportQueueTest extends KernelTestCase
{
    use ReportDatasetTrait;

    #[Test]
    public function itRoutesReportMessageToAsyncTransport(): void
    {
        self::bootKernel();

        $locator = self::getContainer()->get('messenger.senders_locator');
        self::assertInstanceOf(SendersLocatorInterface::class, $locator);

        $senders = iterator_to_array(
            $locator->getSenders(new Envelope(new BuildOrderReport('report-1', 'admin-1'))),
        );

        self::assertArrayHasKey('async', $senders, 'Отчёт должен уходить в фоновую очередь');
    }

    #[Test]
    public function itBuildsReportInWorker(): void
    {
        $this->seedReportDataset();
        self::bootKernel();

        $handler = self::getContainer()->get(BuildOrderReportHandler::class);
        self::assertInstanceOf(BuildOrderReportHandler::class, $handler);

        // Обработчик действительно считает отчёт: слишком длинный период
        // останавливает его доменной ошибкой, а не тихим логом.
        $this->expectException(ReportPeriodTooLong::class);

        $handler(new BuildOrderReport('report-2', 'admin-1', '2024-01-01T00:00:00+03:00', '2026-12-01T00:00:00+03:00'));
    }
}
