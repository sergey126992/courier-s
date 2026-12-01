<?php

declare(strict_types=1);

namespace App\Application\Identity;

use App\Application\Identity\Port\UserAccountRepository;
use App\Domain\Identity\Exception\EmailNotVerified;
use App\Domain\Identity\Exception\RoleChangeForbidden;
use App\Domain\Identity\Exception\UserNotFound;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Изменение собственного профиля.
 *
 * Неподтверждённый email не может менять профиль, роль через профиль
 * не меняется вообще.
 */
final readonly class UpdateProfile
{
    public function __construct(
        private UserAccountRepository $users,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @param array<string, mixed>|null $defaultAddress
     */
    public function __invoke(
        string $userId,
        string $name,
        ?string $phone,
        ?string $company,
        ?array $defaultAddress,
        ?string $role = null,
    ): SenderProfile {
        $account = $this->users->findById($userId);

        if (null === $account) {
            throw UserNotFound::withId($userId);
        }

        if (null !== $role) {
            throw RoleChangeForbidden::create();
        }

        if (!$account->isEmailVerified()) {
            throw EmailNotVerified::create();
        }

        $this->entityManager->wrapInTransaction(function () use ($account, $name, $phone, $company, $defaultAddress): void {
            $this->users->updateProfile($account->id, $name, $phone, $company, $defaultAddress);
        });

        $profile = $this->users->readProfile($account->id);

        if (null === $profile) {
            throw UserNotFound::withId($account->id);
        }

        return $profile;
    }
}
