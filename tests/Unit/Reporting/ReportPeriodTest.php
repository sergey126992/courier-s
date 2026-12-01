<?php

declare(strict_types=1);

namespace App\Tests\Unit\Reporting;

use App\Domain\Reporting\Exception\ReportPeriodTooLong;
use App\Domain\Reporting\ReportPeriod;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Правила периода отчёта (FR-RPT-141…150).
 *
 * Домен проверяется без базы: границы — это моменты времени, поэтому
 * достаточно часов и часового пояса.
 */
final class ReportPeriodTest extends TestCase
{
    private const int MAX_DAYS = 366;

    #[Test]
    public function itDefaultsToStartOfMonthAndNow(): void
    {
        $period = ReportPeriod::resolve(
            null,
            null,
            new \DateTimeImmutable('2026-11-23T10:15:00+03:00'),
            new \DateTimeZone('Europe/Moscow'),
            self::MAX_DAYS,
        );

        self::assertSame('2026-11-01T00:00:00+03:00', $period->from->format(\DATE_ATOM));
        self::assertSame('2026-11-23T10:15:00+03:00', $period->to->format(\DATE_ATOM));
        self::assertSame(22, $period->days);
    }

    #[Test]
    public function itAppliesApplicationTimezoneToValuesWithoutOffset(): void
    {
        $period = ReportPeriod::resolve(
            '2026-11-01 00:00:00',
            '2026-12-01 00:00:00',
            new \DateTimeImmutable('2026-12-15T00:00:00+03:00'),
            new \DateTimeZone('Europe/Moscow'),
            self::MAX_DAYS,
        );

        self::assertSame('2026-11-01T00:00:00+03:00', $period->from->format(\DATE_ATOM));
        self::assertSame('2026-12-01T00:00:00+03:00', $period->to->format(\DATE_ATOM));
        self::assertSame(30, $period->days);
    }

    #[Test]
    public function itNormalizesOffsetToApplicationTimezone(): void
    {
        $period = ReportPeriod::resolve(
            '2026-11-01T00:00:00+00:00',
            '2026-11-02T00:00:00+00:00',
            new \DateTimeImmutable('2026-11-15T00:00:00+03:00'),
            new \DateTimeZone('Europe/Moscow'),
            self::MAX_DAYS,
        );

        self::assertSame('2026-11-01T03:00:00+03:00', $period->from->format(\DATE_ATOM));
        self::assertSame(1, $period->days);
    }

    #[Test]
    public function itRejectsReversedPeriod(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ReportPeriod::resolve(
            '2026-12-01T00:00:00+03:00',
            '2026-11-01T00:00:00+03:00',
            new \DateTimeImmutable('2026-12-15T00:00:00+03:00'),
            new \DateTimeZone('Europe/Moscow'),
            self::MAX_DAYS,
        );
    }

    #[Test]
    public function itRejectsTooLongPeriod(): void
    {
        try {
            ReportPeriod::resolve(
                '2024-01-01T00:00:00+03:00',
                '2026-12-01T00:00:00+03:00',
                new \DateTimeImmutable('2026-12-15T00:00:00+03:00'),
                new \DateTimeZone('Europe/Moscow'),
                self::MAX_DAYS,
            );

            self::fail('Ожидалась ошибка о слишком длинном периоде');
        } catch (ReportPeriodTooLong $exception) {
            self::assertSame('REPORT_PERIOD_TOO_LONG', $exception->errorCode());
            self::assertSame(['field' => 'to', 'details' => ['max_days' => self::MAX_DAYS]], $exception->problemDetails());
        }
    }
}
