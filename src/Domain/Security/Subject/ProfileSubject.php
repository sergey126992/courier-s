<?php

declare(strict_types=1);

namespace App\Domain\Security\Subject;

/**
 * Профиль пользователя как субъект проверки прав.
 */
interface ProfileSubject
{
    /**
     * Идентификатор владельца профиля.
     */
    public function ownerId(): string;

    /**
     * Подтверждён ли email владельца.
     */
    public function emailVerified(): bool;
}
