<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository\Dispatch;

use App\Application\Dispatch\Port\CourierShiftRepository;
use App\Domain\Dispatch\Exception\ShiftZoneNotFound;
use App\Domain\Dispatch\Shift;
use App\Infrastructure\Persistence\Doctrine\Entity\Dispatch\CourierShiftRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Geography\ZoneRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord;
use App\Infrastructure\Persistence\Doctrine\Mapper\Dispatch\ShiftMapper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Реализация порта смен на Doctrine.
 *
 * Репозиторий не коммитит: транзакцию открывает сценарий. В домене зона смены
 * это код, в базе — ссылка, поэтому запись разрешает код в запись зоны и
 * падает, если такой зоны нет.
 */
final readonly class DoctrineCourierShiftRepository implements CourierShiftRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ShiftMapper $mapper,
    ) {
    }

    public function nextIdentity(): string
    {
        return Uuid::v7()->toRfc4122();
    }

    public function findById(string $id): ?Shift
    {
        $record = $this->findRecord($id);

        return null === $record ? null : $this->mapper->toDomain($record);
    }

    public function findOpenByCourier(string $courierId): ?Shift
    {
        if (!Uuid::isValid($courierId)) {
            return null;
        }

        $record = $this->entityManager->createQueryBuilder()
            ->select('s')
            ->from(CourierShiftRecord::class, 's')
            ->where('s.courier = :courier')
            ->andWhere('s.endedAt IS NULL')
            ->setParameter('courier', Uuid::fromString($courierId))
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $record instanceof CourierShiftRecord ? $this->mapper->toDomain($record) : null;
    }

    /**
     * @return list<Shift>
     */
    public function findByCourier(string $courierId): array
    {
        if (!Uuid::isValid($courierId)) {
            return [];
        }

        /** @var list<CourierShiftRecord> $records */
        $records = $this->entityManager->createQueryBuilder()
            ->select('s')
            ->from(CourierShiftRecord::class, 's')
            ->where('s.courier = :courier')
            ->orderBy('s.startedAt', 'ASC')
            ->setParameter('courier', Uuid::fromString($courierId))
            ->getQuery()
            ->getResult();

        $shifts = [];

        foreach ($records as $record) {
            $shifts[] = $this->mapper->toDomain($record);
        }

        return $shifts;
    }

    public function save(Shift $shift): void
    {
        $record = $this->findRecord($shift->id());

        if (null === $record) {
            $this->entityManager->persist(new CourierShiftRecord(
                Uuid::fromString($shift->id()),
                $this->courierReference($shift->courierId()),
                $shift->startedAt(),
                $this->zoneReference($shift->zoneCode()),
                $shift->endedAt(),
            ));

            return;
        }

        $endedAt = $shift->endedAt();

        if (null !== $endedAt && $record->isOpen()) {
            $record->close($endedAt);
        }
    }

    private function findRecord(string $id): ?CourierShiftRecord
    {
        if (!Uuid::isValid($id)) {
            return null;
        }

        $record = $this->entityManager->find(CourierShiftRecord::class, Uuid::fromString($id));

        return $record instanceof CourierShiftRecord ? $record : null;
    }

    private function courierReference(string $courierId): UserRecord
    {
        $courier = $this->entityManager->find(UserRecord::class, Uuid::fromString($courierId));

        if (!$courier instanceof UserRecord) {
            throw new \LogicException(\sprintf('Курьер "%s" не найден.', $courierId));
        }

        return $courier;
    }

    private function zoneReference(?string $zoneCode): ?ZoneRecord
    {
        if (null === $zoneCode) {
            return null;
        }

        $zone = $this->entityManager->createQueryBuilder()
            ->select('z')
            ->from(ZoneRecord::class, 'z')
            ->where('LOWER(z.code) = :code')
            ->setParameter('code', mb_strtolower($zoneCode))
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        if (!$zone instanceof ZoneRecord) {
            throw ShiftZoneNotFound::withCode($zoneCode);
        }

        return $zone;
    }
}
