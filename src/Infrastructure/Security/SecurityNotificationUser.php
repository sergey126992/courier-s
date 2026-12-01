<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Application\Notifications\NotificationUser;
use App\Application\Notifications\Port\CurrentNotificationUser;
use App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Получатель уведомлений из текущего токена безопасности.
 *
 * Роль берётся из домена (`Role` у записи пользователя), а не выводится из
 * строк `ROLE_*` в шаблоне или компоненте.
 */
final readonly class SecurityNotificationUser implements CurrentNotificationUser
{
    public function __construct(
        private Security $security,
    ) {
    }

    public function current(): ?NotificationUser
    {
        $user = $this->security->getUser();

        if (!$user instanceof UserInterface || !$user instanceof UserRecord) {
            return null;
        }

        return new NotificationUser($user->getUserIdentifier(), $user->role());
    }
}
