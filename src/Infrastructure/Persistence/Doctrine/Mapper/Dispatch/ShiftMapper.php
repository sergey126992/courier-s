<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Mapper\Dispatch;

use App\Domain\Dispatch\Shift;
use App\Infrastructure\Persistence\Doctrine\Entity\Dispatch\CourierShiftRecord;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Маппер «запись смены ↔ домен».
 *
 * В домене зона смены — код (домен не знает про записи), в базе — ссылка:
 * преобразование делает эта граница. Время приводится к часовому поясу
 * приложения: база отдаёт `timestamptz` в UTC, а клиенту нужен офсет Москвы.
 */
final readonly class ShiftMapper
{
    private \DateTimeZone $timezone;

    public function __construct(
        #[Autowire('%courier.timezone%')]
        string $timezone,
    ) {
        $this->timezone = new \DateTimeZone($timezone);
    }

    public function toDomain(CourierShiftRecord $record): Shift
    {
        return new Shift(
            $record->id()->toRfc4122(),
            $record->courier()->id()->toRfc4122(),
            $record->startedAt()->setTimezone($this->timezone),
            $record->zone()?->code(),
            $record->endedAt()?->setTimezone($this->timezone),
        );
    }
}
