<?php

declare(strict_types=1);

namespace App\Tests\Support\Security;

use App\Domain\Identity\Role;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Токены для юнит-тестов Voter'ов: гость и пользователь нужной роли.
 */
final class VoterTokens
{
    public static function guest(): TokenInterface
    {
        return new NullToken();
    }

    public static function actor(string $id, Role $role): TokenInterface
    {
        return new UsernamePasswordToken(new ActorStub($id, $role), 'main', [$role->securityRole(), 'ROLE_USER']);
    }
}
