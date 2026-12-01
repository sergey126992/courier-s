<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Domain\Pricing\Exception\InvalidPeakHourSchedule;

/**
 * Расписание часов пик: интервалы времени в заданном часовом поясе.
 *
 * Границы интервалов включаются. Часовой пояс передаётся снаружи:
 * домен не читает конфигурацию приложения.
 */
final readonly class PeakHourSchedule
{
    /**
     * @param list<string> $intervals интервалы в формате «ЧЧ:ММ-ЧЧ:ММ»
     *
     * @throws InvalidPeakHourSchedule интервал задан неверно
     */
    public function __construct(
        private array $intervals,
        private string $timezone,
    ) {
        foreach ($this->intervals as $interval) {
            if (1 !== preg_match('/^([01]\d|2[0-3]):[0-5]\d-([01]\d|2[0-3]):[0-5]\d$/', $interval)) {
                throw InvalidPeakHourSchedule::forInterval($interval);
            }
        }
    }

    /**
     * Попадает ли момент в один из интервалов часа пик.
     */
    public function isPeakHour(\DateTimeImmutable $at): bool
    {
        $time = $at->setTimezone(new \DateTimeZone($this->timezone))->format('H:i');

        foreach ($this->intervals as $interval) {
            [$from, $to] = explode('-', $interval);

            if ($time >= $from && $time <= $to) {
                return true;
            }
        }

        return false;
    }

    /**
     * Часовой пояс, в котором трактуются интервалы.
     */
    public function timezone(): string
    {
        return $this->timezone;
    }

    /**
     * Интервалы часа пик.
     *
     * @return list<string>
     */
    public function intervals(): array
    {
        return $this->intervals;
    }
}
