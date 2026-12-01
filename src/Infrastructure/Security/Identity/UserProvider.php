<?php

declare(strict_types=1);

namespace App\Infrastructure\Security\Identity;

use App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Загружает пользователя по id (JWT) или email (форма входа).
 *
 * @implements UserProviderInterface<UserRecord>
 */
final readonly class UserProvider implements UserProviderInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function loadUserByIdentifier(string $identifier): UserInterface
    {
        $repository = $this->entityManager->getRepository(UserRecord::class);

        $record = Uuid::isValid($identifier)
            ? $repository->find(Uuid::fromString($identifier))
            : $repository->findOneBy(['email' => mb_strtolower($identifier)]);

        if (!$record instanceof UserRecord) {
            throw new UserNotFoundException(\sprintf('Пользователь "%s" не найден.', $identifier));
        }

        return $record;
    }

    public function refreshUser(UserInterface $user): UserInterface
    {
        return $this->loadUserByIdentifier($user->getUserIdentifier());
    }

    public function supportsClass(string $class): bool
    {
        return UserRecord::class === $class;
    }
}
