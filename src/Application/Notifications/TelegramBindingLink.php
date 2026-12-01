<?php

declare(strict_types=1);

namespace App\Application\Notifications;

/**
 * Одноразовая deep-link для привязки Telegram (FR-NTF-404…420).
 *
 * Ссылка показывается пользователю и не логируется: токен живёт только
 * в ответе сервиса и в URL, который открывает пользователь.
 */
final readonly class TelegramBindingLink
{
    public function __construct(
        public string $deepLink,
        public string $expiresAt,
        public string $status,
    ) {
    }
}
