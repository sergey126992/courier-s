<?php

declare(strict_types=1);

namespace App\Application\Notifications;

use App\Domain\Identity\Role;

/**
 * Получатель уведомлений из аутентифицированной сессии.
 *
 * Идентификатор пользователя и роль берутся из домена; в свойства
 * компонентов и в URL они не попадают (FR-NTF-461).
 */
final readonly class NotificationUser
{
    public function __construct(
        public string $uuid,
        public Role $role,
    ) {
    }
}
