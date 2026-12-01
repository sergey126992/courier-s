<?php

declare(strict_types=1);

namespace App\Application\Notifications\Port;

use App\Application\Notifications\NotificationUser;

/**
 * Текущий получатель уведомлений.
 *
 * Порт без зависимостей от фреймворка: кто именно вошёл и какая у него
 * роль, знает инфраструктура безопасности.
 */
interface CurrentNotificationUser
{
    /**
     * `null` — пользователь не аутентифицирован.
     */
    public function current(): ?NotificationUser;
}
