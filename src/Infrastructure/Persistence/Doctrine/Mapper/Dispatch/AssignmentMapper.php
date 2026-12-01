<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Mapper\Dispatch;

use App\Domain\Dispatch\Assignment;
use App\Domain\Dispatch\AssignmentStatus;
use App\Infrastructure\Persistence\Doctrine\Entity\Dispatch\AssignmentRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Order\OrderRecord;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Uid\Uuid;

/**
 * Маппер «запись назначения ↔ домен».
 *
 * Время приводится к часовому поясу приложения: база отдаёт `timestamptz`
 * в UTC, а клиенту нужен офсет Москвы.
 */
final readonly class AssignmentMapper
{
    private \DateTimeZone $timezone;

    public function __construct(
        #[Autowire('%courier.timezone%')]
        string $timezone,
    ) {
        $this->timezone = new \DateTimeZone($timezone);
    }

    public function toDomain(AssignmentRecord $record): Assignment
    {
        $distance = $record->distanceToPickupKm();

        return new Assignment(
            $record->id()->toRfc4122(),
            $record->order()->id()->toRfc4122(),
            $record->courier()->id()->toRfc4122(),
            AssignmentStatus::from($record->status()),
            $record->strategy(),
            null === $distance ? null : (float) $distance,
            $record->assignedAt()->setTimezone($this->timezone),
        );
    }

    public function toRecord(Assignment $assignment, OrderRecord $order, UserRecord $courier): AssignmentRecord
    {
        $distance = $assignment->distanceToPickupKm();

        return new AssignmentRecord(
            Uuid::fromString($assignment->id()),
            $order,
            $courier,
            $assignment->status()->value,
            $assignment->strategy(),
            null === $distance ? null : number_format($distance, 3, '.', ''),
            $assignment->assignedAt(),
        );
    }
}
