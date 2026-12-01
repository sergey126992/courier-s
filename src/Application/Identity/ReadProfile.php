<?php

declare(strict_types=1);

namespace App\Application\Identity;

use App\Application\Identity\Port\UserAccountRepository;
use App\Domain\Identity\Exception\UserNotFound;

/**
 * Чтение собственного профиля.
 */
final readonly class ReadProfile
{
    public function __construct(
        private UserAccountRepository $users,
    ) {
    }

    public function __invoke(string $userId): SenderProfile
    {
        $profile = $this->users->readProfile($userId);

        if (null === $profile) {
            throw UserNotFound::withId($userId);
        }

        return $profile;
    }
}
