<?php

declare(strict_types=1);

namespace App\Application\Identity\Port;

/**
 * Отправка письма с подтверждением email. Реализация — Mailer + Messenger.
 */
interface EmailVerificationSender
{
    public function send(string $userId, string $email, string $name): void;
}
