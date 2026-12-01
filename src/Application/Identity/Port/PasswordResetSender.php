<?php

declare(strict_types=1);

namespace App\Application\Identity\Port;

/**
 * Отправка письма со ссылкой восстановления пароля.
 */
interface PasswordResetSender
{
    public function send(string $userId, string $email, string $name, string $token): void;
}
