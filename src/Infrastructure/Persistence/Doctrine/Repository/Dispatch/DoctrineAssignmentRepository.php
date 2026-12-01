<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository\Dispatch;

use App\Application\Dispatch\Port\AssignmentRepository;
use App\Domain\Dispatch\Assignment;
use App\Domain\Dispatch\AssignmentStatus;
use App\Infrastructure\Persistence\Doctrine\Entity\Dispatch\AssignmentRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Order\OrderRecord;
use App\Infrastructure\Persistence\Doctrine\Mapper\Dispatch\AssignmentMapper;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Реализация порта назначений.
 *
 * `lockCourier` берёт пессимистичную блокировку строки курьера: это второй
 * из двух инструментов ADR-0003. Заказ защищён оптимистичной блокировкой
 * (`#[Version]`), курьер — блокировкой строки, потому что проверка «свободен»
 * и создание назначения обязаны быть атомарными.
 */
final readonly class DoctrineAssignmentRepository implements AssignmentRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private AssignmentMapper $mapper,
    ) {
    }

    public function nextIdentity(): string
    {
        return Uuid::v7()->toRfc4122();
    }

    public function findById(string $id): ?Assignment
    {
        $record = $this->findRecord($id);

        return null === $record ? null : $this->mapper->toDomain($record);
    }

    public function findActiveByOrder(string $orderId): ?Assignment
    {
        if (!Uuid::isValid($orderId)) {
            return null;
        }

        $record = $this->entityManager->createQueryBuilder()
            ->select('a')
            ->from(AssignmentRecord::class, 'a')
            ->where('a.order = :order')
            ->andWhere('a.status IN (:statuses)')
            ->setParameter('order', Uuid::fromString($orderId))
            ->setParameter('statuses', array_map(static fn (AssignmentStatus $status): string => $status->value, AssignmentStatus::active()))
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $record instanceof AssignmentRecord ? $this->mapper->toDomain($record) : null;
    }

    public function hasActiveByCourier(string $courierId): bool
    {
        if (!Uuid::isValid($courierId)) {
            return false;
        }

        $count = $this->entityManager->createQueryBuilder()
            ->select('COUNT(a.id)')
            ->from(AssignmentRecord::class, 'a')
            ->where('a.courier = :courier')
            ->andWhere('a.status IN (:statuses)')
            ->setParameter('courier', Uuid::fromString($courierId))
            ->setParameter('statuses', array_map(static fn (AssignmentStatus $status): string => $status->value, AssignmentStatus::active()))
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $count > 0;
    }

    public function lockCourier(string $courierId): void
    {
        if (!Uuid::isValid($courierId)) {
            return;
        }

        $this->entityManager->createQuery('SELECT u FROM '.UserRecord::class.' u WHERE u.id = :id')
            ->setParameter('id', Uuid::fromString($courierId))
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();
    }

    public function save(Assignment $assignment): void
    {
        if (null !== $this->findRecord($assignment->id())) {
            return;
        }

        $order = $this->entityManager->find(OrderRecord::class, Uuid::fromString($assignment->orderId()));
        $courier = $this->entityManager->find(UserRecord::class, Uuid::fromString($assignment->courierId()));

        if (!$order instanceof OrderRecord || !$courier instanceof UserRecord) {
            throw new \LogicException('Назначение ссылается на несуществующий заказ или курьера.');
        }

        $this->entityManager->persist($this->mapper->toRecord($assignment, $order, $courier));
    }

    private function findRecord(string $id): ?AssignmentRecord
    {
        if (!Uuid::isValid($id)) {
            return null;
        }

        $record = $this->entityManager->find(AssignmentRecord::class, Uuid::fromString($id));

        return $record instanceof AssignmentRecord ? $record : null;
    }
}
