<?php

declare(strict_types=1);

namespace App\Application\Identity;

use App\Application\Identity\Port\UserAccountRepository;
use App\Domain\Identity\Exception\UserNotFound;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Подтверждение email. Повторное подтверждение — не ошибка.
 */
final readonly class ConfirmEmail
{
    public function __construct(
        private UserAccountRepository $users,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(string $userId): void
    {
        $account = $this->users->findById($userId);

        if (null === $account) {
            throw UserNotFound::withId($userId);
        }

        if ($account->isEmailVerified()) {
            return;
        }

        $this->entityManager->wrapInTransaction(function () use ($account): void {
            $this->users->markEmailVerified($account->id, new \DateTimeImmutable());
        });
    }
}
