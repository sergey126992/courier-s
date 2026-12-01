<?php

declare(strict_types=1);

namespace App\Domain\Pricing\Exception;

use App\Domain\Exception\DomainException;

/**
 * Некорректный интервал часов пик.
 */
final class InvalidPeakHourSchedule extends DomainException
{
    public static function forInterval(string $interval): self
    {
        return new self(
            \sprintf('Интервал часа пик обязан иметь вид «ЧЧ:ММ-ЧЧ:ММ», получено «%s».', $interval),
            'INVALID_PEAK_HOUR_SCHEDULE',
        );
    }
}
