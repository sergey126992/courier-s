<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository\Tracking;

use App\Application\Tracking\Port\TrackingPointRepository;
use App\Domain\Geography\Coordinates;
use App\Domain\Tracking\TrackingPoint;
use App\Domain\Tracking\TrackingPointSource;
use App\Infrastructure\Persistence\Doctrine\Entity\Dispatch\AssignmentRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Order\OrderRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Tracking\TrackingPointRecord;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Лента геоточек на Doctrine (FR-TRK-102).
 *
 * В контракте есть только добавление: изменять и удалять записи нечем.
 */
final readonly class DoctrineTrackingPointRepository implements TrackingPointRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function append(string $assignmentId, string $orderId, string $courierId, TrackingPoint $point): void
    {
        // Ссылки, а не загрузка: точка не нуждается в полях связанных записей.
        $assignment = $this->entityManager->getReference(AssignmentRecord::class, Uuid::fromString($assignmentId));
        $order = $this->entityManager->getReference(OrderRecord::class, Uuid::fromString($orderId));
        $courier = $this->entityManager->getReference(UserRecord::class, Uuid::fromString($courierId));

        \assert($assignment instanceof AssignmentRecord);
        \assert($order instanceof OrderRecord);
        \assert($courier instanceof UserRecord);

        $this->entityManager->persist(new TrackingPointRecord(
            Uuid::v7(),
            $assignment,
            $order,
            $courier,
            number_format($point->coordinates()->latitude(), 6, '.', ''),
            number_format($point->coordinates()->longitude(), 6, '.', ''),
            $point->source()->value,
            $point->recordedAt(),
        ));
        $this->entityManager->flush();
    }

    public function lastForAssignment(string $assignmentId): ?TrackingPoint
    {
        if (!Uuid::isValid($assignmentId)) {
            return null;
        }

        $record = $this->entityManager->createQueryBuilder()
            ->select('p')
            ->from(TrackingPointRecord::class, 'p')
            ->where('IDENTITY(p.assignment) = :assignment')
            ->orderBy('p.recordedAt', 'DESC')
            ->addOrderBy('p.id', 'DESC')
            ->setParameter('assignment', Uuid::fromString($assignmentId))
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        if (!$record instanceof TrackingPointRecord) {
            return null;
        }

        return new TrackingPoint(
            new Coordinates((float) $record->latitude(), (float) $record->longitude()),
            $record->recordedAt(),
            TrackingPointSource::from($record->source()),
        );
    }

    public function countForAssignment(string $assignmentId): int
    {
        if (!Uuid::isValid($assignmentId)) {
            return 0;
        }

        $count = $this->entityManager->createQueryBuilder()
            ->select('COUNT(p.id)')
            ->from(TrackingPointRecord::class, 'p')
            ->where('IDENTITY(p.assignment) = :assignment')
            ->setParameter('assignment', Uuid::fromString($assignmentId))
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $count;
    }
}
