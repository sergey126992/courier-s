<?php

declare(strict_types=1);

namespace App\Application\Identity\Port;

use App\Application\Identity\SenderProfile;
use App\Application\Identity\UserAccount;
use App\Domain\Identity\Role;

/**
 * Порт хранения пользователей. Реализация — Doctrine в Infrastructure.
 */
interface UserAccountRepository
{
    public function findById(string $id): ?UserAccount;

    public function findByEmail(string $email): ?UserAccount;

    public function emailExists(string $email): bool;

    public function create(string $email, string $passwordHash, string $name, Role $role): UserAccount;

    public function markEmailVerified(string $id, \DateTimeImmutable $at): void;

    /**
     * Меняет пароль и отзывает ранее выданные токены доступа.
     */
    public function changePassword(string $id, string $passwordHash): void;

    /**
     * @param array<string, mixed>|null $defaultAddress
     */
    public function updateProfile(string $id, string $name, ?string $phone, ?string $company, ?array $defaultAddress): void;

    public function readProfile(string $id): ?SenderProfile;
}
