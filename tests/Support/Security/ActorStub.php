<?php

declare(strict_types=1);

namespace App\Tests\Support\Security;

use App\Domain\Identity\Role;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Актор для юнит-тестов Voter'ов: идентификатор и роль, без базы и хешей.
 */
final readonly class ActorStub implements UserInterface
{
    public function __construct(
        private string $id,
        private Role $role,
    ) {
    }

    public function getUserIdentifier(): string
    {
        return $this->id;
    }

    /**
     * @return list<string>
     */
    public function getRoles(): array
    {
        return [$this->role->securityRole(), 'ROLE_USER'];
    }

    public function eraseCredentials(): void
    {
    }
}
