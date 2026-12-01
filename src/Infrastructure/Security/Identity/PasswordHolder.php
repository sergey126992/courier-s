<?php

declare(strict_types=1);

namespace App\Infrastructure\Security\Identity;

use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;

/**
 * Носитель хеша пароля для проверки без загрузки пользователя.
 */
final readonly class PasswordHolder implements PasswordAuthenticatedUserInterface
{
    public function __construct(
        private string $passwordHash,
    ) {
    }

    public function getPassword(): string
    {
        return $this->passwordHash;
    }
}
