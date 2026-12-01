<?php

declare(strict_types=1);

namespace App\Application\Identity\Port;

/**
 * Хеширование и проверка паролей. Реализация — PasswordHasherInterface.
 */
interface PasswordVerifier
{
    public function verify(string $plainPassword, string $passwordHash): bool;

    public function hash(string $plainPassword): string;
}
