<?php

declare(strict_types=1);

namespace App\Infrastructure\Security\Voter;

use App\Domain\Identity\Role;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Общие вопросы к текущему пользователю: кто он и какая у него роль.
 *
 * Роли берутся из токена (они уже вычислены доменом), а не из базы:
 * Voter не ходит в хранилище и остаётся дешёвым.
 */
trait ResolvesActorTrait
{
    private function actorId(TokenInterface $token): ?string
    {
        $user = $token->getUser();

        return $user instanceof UserInterface ? $user->getUserIdentifier() : null;
    }

    private function isAuthenticated(TokenInterface $token): bool
    {
        return $token->getUser() instanceof UserInterface;
    }

    private function hasRole(TokenInterface $token, Role $role): bool
    {
        return \in_array($role->securityRole(), $token->getRoleNames(), true);
    }

    /**
     * Владелец сравнивается по идентификатору, а не по совпадению объектов.
     */
    private function isOwner(TokenInterface $token, string $ownerId): bool
    {
        $actorId = $this->actorId($token);

        return null !== $actorId && $actorId === $ownerId;
    }
}
