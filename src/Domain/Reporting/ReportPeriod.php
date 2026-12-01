<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Reporting\Exception\ReportPeriodTooLong;

/**
 * Период отчёта: полуинтервал моментов `[from, to)`.
 *
 * Границы — именно моменты времени, а не календарные даты: поэтому переход на
 * летнее время и разница часовых поясов не создают неоднозначности, а длина
 * периода считается в абсолютных секундах (FR-RPT-142, FR-RPT-147, FR-RPT-149).
 */
final readonly class ReportPeriod
{
    private function __construct(
        public \DateTimeImmutable $from,
        public \DateTimeImmutable $to,
        public int $days,
        public int $maxDays,
    ) {
    }

    /**
     * Собирает период из параметров запроса.
     *
     * Значения без смещения трактуются в таймзоне приложения и возвращаются
     * уже нормализованными — клиент видит, как именно поняты границы
     * (FR-RPT-143, FR-RPT-148). Умолчания: `from` — начало месяца значения
     * `to`, `to` — текущий момент (FR-RPT-144).
     *
     * @param int $maxDays предельная длительность из конфигурации
     *
     * @throws ReportPeriodTooLong когда период длиннее допустимого
     */
    public static function resolve(
        ?string $from,
        ?string $to,
        \DateTimeImmutable $now,
        \DateTimeZone $timezone,
        int $maxDays,
    ): self {
        $end = null === $to ? $now->setTimezone($timezone) : self::parse($to, $timezone);

        $start = null === $from
            ? $end->modify('first day of this month')->setTime(0, 0)
            : self::parse($from, $timezone);

        $start = $start->setTimezone($timezone);
        $end = $end->setTimezone($timezone);

        if ($end <= $start) {
            throw new \InvalidArgumentException('Конец периода должен быть позже начала.');
        }

        $seconds = $end->getTimestamp() - $start->getTimestamp();
        $days = intdiv($seconds, 86400);

        if ($seconds > $maxDays * 86400) {
            throw ReportPeriodTooLong::make($maxDays);
        }

        return new self($start, $end, $days, $maxDays);
    }

    /**
     * Разбор ISO-8601: смещение в значении имеет приоритет над таймзоной приложения.
     */
    private static function parse(string $value, \DateTimeZone $timezone): \DateTimeImmutable
    {
        return new \DateTimeImmutable($value, $timezone);
    }
}
