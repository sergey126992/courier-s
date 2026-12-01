<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Pricing;

use App\Domain\Pricing\Exception\InvalidPeakHourSchedule;
use App\Domain\Pricing\PeakHourSchedule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Часы пик: интервалы в часовом поясе приложения, границы включаются.
 */
final class PeakHourScheduleTest extends TestCase
{
    #[Test]
    #[DataProvider('moments')]
    public function itDetectsPeakHours(string $moment, bool $expected): void
    {
        $schedule = new PeakHourSchedule(['07:00-10:00', '17:00-20:00'], 'Europe/Moscow');

        self::assertSame($expected, $schedule->isPeakHour(new \DateTimeImmutable($moment)));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function moments(): iterable
    {
        yield 'до начала' => ['2026-03-01 06:59:00', false];
        yield 'начало интервала' => ['2026-03-01 07:00:00', true];
        yield 'середина' => ['2026-03-01 09:30:00', true];
        yield 'конец интервала' => ['2026-03-01 10:00:00', true];
        yield 'после интервала' => ['2026-03-01 15:00:00', false];
        yield 'вечерний час пик' => ['2026-03-01 18:30:00', true];
    }

    #[Test]
    public function itAppliesTheApplicationTimezone(): void
    {
        $schedule = new PeakHourSchedule(['07:00-10:00'], 'Europe/Moscow');

        // 05:30 UTC — это 08:30 по Москве: час пик.
        self::assertTrue($schedule->isPeakHour(new \DateTimeImmutable('2026-03-01 05:30:00', new \DateTimeZone('UTC'))));
    }

    #[Test]
    public function itRejectsMalformedInterval(): void
    {
        $this->expectException(InvalidPeakHourSchedule::class);

        new PeakHourSchedule(['7-10'], 'Europe/Moscow');
    }
}
