<?php

declare(strict_types=1);

namespace App\Application\Identity;

use App\Domain\Identity\Role;

/**
 * Read-модель пользователя для сценариев.
 */
final readonly class UserAccount
{
    public function __construct(
        public string $id,
        public string $email,
        public string $passwordHash,
        public string $name,
        public Role $role,
        public ?\DateTimeImmutable $emailVerifiedAt,
    ) {
    }

    public function isEmailVerified(): bool
    {
        return null !== $this->emailVerifiedAt;
    }
}
