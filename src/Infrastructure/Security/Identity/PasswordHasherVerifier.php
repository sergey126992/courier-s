<?php

declare(strict_types=1);

namespace App\Infrastructure\Security\Identity;

use App\Application\Identity\Port\PasswordVerifier;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Проверка и вычисление хеша пароля штатным PasswordHasher.
 */
final readonly class PasswordHasherVerifier implements PasswordVerifier
{
    public function __construct(
        private UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    public function verify(string $plainPassword, string $passwordHash): bool
    {
        return $this->passwordHasher->isPasswordValid(new PasswordHolder($passwordHash), $plainPassword);
    }

    public function hash(string $plainPassword): string
    {
        return $this->passwordHasher->hashPassword(new PasswordHolder(''), $plainPassword);
    }
}
