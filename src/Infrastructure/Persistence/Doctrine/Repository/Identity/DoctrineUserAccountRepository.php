<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository\Identity;

use App\Application\Identity\Port\UserAccountRepository as UserAccountRepositoryPort;
use App\Application\Identity\SenderProfile;
use App\Application\Identity\UserAccount;
use App\Domain\Identity\Role;
use App\Infrastructure\Persistence\Doctrine\Entity\Identity\SenderProfileRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Symfony\Component\Uid\Uuid;

/**
 * Реализация порта хранения пользователей на Doctrine.
 */
final readonly class DoctrineUserAccountRepository implements UserAccountRepositoryPort
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function findById(string $id): ?UserAccount
    {
        $record = $this->findRecord($id);

        return null === $record ? null : self::toAccount($record);
    }

    public function findByEmail(string $email): ?UserAccount
    {
        $record = $this->users()
            ->createQueryBuilder('u')
            ->where('LOWER(u.email) = :email')
            ->setParameter('email', mb_strtolower(trim($email)))
            ->getQuery()
            ->getOneOrNullResult();

        return $record instanceof UserRecord ? self::toAccount($record) : null;
    }

    public function emailExists(string $email): bool
    {
        $count = $this->users()
            ->createQueryBuilder('u')
            ->select('COUNT(u.id)')
            ->where('LOWER(u.email) = :email')
            ->setParameter('email', mb_strtolower(trim($email)))
            ->getQuery()
            ->getSingleScalarResult();

        return null !== $count && (int) $count > 0;
    }

    public function create(string $email, string $passwordHash, string $name, Role $role): UserAccount
    {
        $record = new UserRecord(Uuid::v7(), mb_strtolower($email), $passwordHash, $name, $role);
        $this->entityManager->persist($record);
        $this->entityManager->flush();

        return self::toAccount($record);
    }

    public function markEmailVerified(string $id, \DateTimeImmutable $at): void
    {
        $record = $this->findRecord($id);

        if (null === $record) {
            return;
        }

        $record->markEmailVerified($at);
        $this->entityManager->flush();
    }

    public function changePassword(string $id, string $passwordHash): void
    {
        $record = $this->findRecord($id);

        if (null === $record) {
            return;
        }

        $record->changePassword($passwordHash);
        $this->entityManager->flush();
    }

    public function updateProfile(string $id, string $name, ?string $phone, ?string $company, ?array $defaultAddress): void
    {
        $record = $this->findRecord($id);

        if (null === $record) {
            return;
        }

        $record->rename($name);

        $needsProfile = null !== $phone || null !== $company || null !== $defaultAddress;
        $profile = $record->senderProfile();

        if (null === $profile && $needsProfile) {
            $profile = new SenderProfileRecord(Uuid::v7(), $record);
            $record->setSenderProfile($profile);
            $this->entityManager->persist($profile);
        }

        $profile?->patch($phone, $company, $defaultAddress);

        $this->entityManager->flush();
    }

    public function readProfile(string $id): ?SenderProfile
    {
        $record = $this->findRecord($id);

        if (null === $record) {
            return null;
        }

        $profile = $record->senderProfile();

        return new SenderProfile(
            $record->id()->toRfc4122(),
            $record->email(),
            $record->name(),
            $record->role()->value,
            null !== $record->emailVerifiedAt(),
            $profile?->phone(),
            $profile?->company(),
            $profile?->defaultAddress(),
        );
    }

    private function findRecord(string $id): ?UserRecord
    {
        if (!Uuid::isValid($id)) {
            return null;
        }

        $record = $this->users()->find(Uuid::fromString($id));

        return $record instanceof UserRecord ? $record : null;
    }

    /**
     * @return EntityRepository<UserRecord>
     */
    private function users(): EntityRepository
    {
        return $this->entityManager->getRepository(UserRecord::class);
    }

    private static function toAccount(UserRecord $record): UserAccount
    {
        return new UserAccount(
            $record->id()->toRfc4122(),
            $record->email(),
            $record->passwordHash(),
            $record->name(),
            $record->role(),
            $record->emailVerifiedAt(),
        );
    }
}
