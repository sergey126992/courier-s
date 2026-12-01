<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\Identity\Role;

/**
 * Автор перехода статуса: кто и в какой роли меняет заказ.
 *
 * Домен не знает о токенах и сессиях: вызывающий слой передаёт уже разрешённого
 * действующего пользователя, а право на действие проверяет guard Workflow.
 */
final readonly class TransitionAuthor
{
    private string $actorId;

    /**
     * @throws Exception\InvalidTransitionAuthor идентификатор автора пуст
     */
    public function __construct(
        string $actorId,
        private Role $role,
    ) {
        $trimmed = trim($actorId);

        if ('' === $trimmed) {
            throw Exception\InvalidTransitionAuthor::create();
        }

        $this->actorId = $trimmed;
    }

    /**
     * Идентификатор действующего пользователя.
     */
    public function actorId(): string
    {
        return $this->actorId;
    }

    /**
     * Роль, в которой действует пользователь.
     */
    public function role(): Role
    {
        return $this->role;
    }
}
