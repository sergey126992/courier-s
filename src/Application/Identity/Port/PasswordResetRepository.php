<?php

declare(strict_types=1);

namespace App\Application\Identity\Port;

/**
 * Хранение одноразовых токенов восстановления пароля.
 *
 * Хранится только хеш токена: сама ссылка из письма в базе не появляется.
 */
interface PasswordResetRepository
{
    /**
     * Заменяет все прежние токены пользователя новым.
     */
    public function replaceForUser(string $userId, string $tokenHash, \DateTimeImmutable $expiresAt): void;

    /**
     * Помечает токен использованным и возвращает идентификатор пользователя.
     *
     * Возвращает null, если токен неизвестен, уже использован или истёк.
     */
    public function consume(string $tokenHash, \DateTimeImmutable $now): ?string;

    /**
     * Гасит оставшиеся токены пользователя (после успешной смены пароля).
     */
    public function invalidateForUser(string $userId): void;
}
