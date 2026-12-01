<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository\Identity;

use App\Application\Identity\Port\PasswordResetRepository as PasswordResetRepositoryPort;
use App\Infrastructure\Persistence\Doctrine\Entity\Identity\PasswordResetRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Symfony\Component\Uid\Uuid;

/**
 * Реализация хранения токенов восстановления пароля на Doctrine.
 */
final readonly class DoctrinePasswordResetRepository implements PasswordResetRepositoryPort
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function replaceForUser(string $userId, string $tokenHash, \DateTimeImmutable $expiresAt): void
    {
        $user = $this->findUser($userId);

        if (null === $user) {
            return;
        }

        // Прежние ссылки перестают работать: активной может быть только последняя.
        $this->invalidateForUser($userId);

        $this->entityManager->persist(new PasswordResetRecord(Uuid::v7(), $user, $tokenHash, $expiresAt));
        $this->entityManager->flush();
    }

    public function consume(string $tokenHash, \DateTimeImmutable $now): ?string
    {
        $record = $this->records()->findOneBy(['tokenHash' => $tokenHash]);

        if (!$record instanceof PasswordResetRecord || !$record->isUsable($now)) {
            return null;
        }

        $record->markUsed($now);
        $this->entityManager->flush();

        return $record->user()->id()->toRfc4122();
    }

    public function invalidateForUser(string $userId): void
    {
        $user = $this->findUser($userId);

        if (null === $user) {
            return;
        }

        foreach ($this->records()->findBy(['user' => $user]) as $record) {
            $this->entityManager->remove($record);
        }

        $this->entityManager->flush();
    }

    private function findUser(string $userId): ?UserRecord
    {
        if (!Uuid::isValid($userId)) {
            return null;
        }

        $user = $this->entityManager->find(UserRecord::class, Uuid::fromString($userId));

        return $user instanceof UserRecord ? $user : null;
    }

    /**
     * @return EntityRepository<PasswordResetRecord>
     */
    private function records(): EntityRepository
    {
        return $this->entityManager->getRepository(PasswordResetRecord::class);
    }
}
