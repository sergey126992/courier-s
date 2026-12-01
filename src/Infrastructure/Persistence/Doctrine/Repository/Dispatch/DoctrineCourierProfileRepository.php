<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository\Dispatch;

use App\Application\Dispatch\Port\CourierProfileRepository;
use App\Domain\Dispatch\CourierProfile;
use App\Infrastructure\Persistence\Doctrine\Entity\Dispatch\CourierProfileRecord;
use App\Infrastructure\Persistence\Doctrine\Mapper\Dispatch\CourierProfileMapper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Реализация порта профилей курьеров.
 */
final readonly class DoctrineCourierProfileRepository implements CourierProfileRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private CourierProfileMapper $mapper,
    ) {
    }

    public function findByUser(string $courierId): ?CourierProfile
    {
        if (!Uuid::isValid($courierId)) {
            return null;
        }

        $record = $this->entityManager->createQueryBuilder()
            ->select('p')
            ->from(CourierProfileRecord::class, 'p')
            ->where('p.user = :user')
            ->setParameter('user', Uuid::fromString($courierId))
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $record instanceof CourierProfileRecord ? $this->mapper->toDomain($record) : null;
    }
}
