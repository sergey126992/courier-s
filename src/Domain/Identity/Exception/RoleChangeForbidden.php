<?php

declare(strict_types=1);

namespace App\Domain\Identity\Exception;

use App\Domain\Exception\DomainException;

/**
 * Роль нельзя изменить через профиль: роли назначаются администратором.
 */
final class RoleChangeForbidden extends DomainException
{
    public static function create(): self
    {
        return new self('Роль нельзя изменить через профиль.', 'ROLE_CHANGE_FORBIDDEN');
    }
}
