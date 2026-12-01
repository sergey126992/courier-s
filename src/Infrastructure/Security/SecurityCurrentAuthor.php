<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Application\Dispatch\CurrentAuthor;
use App\Domain\Identity\Role;
use App\Domain\Order\TransitionAuthor;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Автор действия из текущего пользователя.
 */
final readonly class SecurityCurrentAuthor implements CurrentAuthor
{
    public function __construct(
        private Security $security,
    ) {
    }

    public function dispatcher(): TransitionAuthor
    {
        return new TransitionAuthor($this->currentUserId(), Role::Dispatcher);
    }

    public function sender(): TransitionAuthor
    {
        return new TransitionAuthor($this->currentUserId(), Role::Sender);
    }

    private function currentUserId(): string
    {
        $user = $this->security->getUser();

        return $user instanceof UserInterface ? $user->getUserIdentifier() : '';
    }
}
