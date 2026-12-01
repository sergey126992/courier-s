<?php

declare(strict_types=1);

namespace App\Domain\Identity;

/**
 * Роль пользователя.
 *
 * Права описаны доменными строками: HTTP-слой и Voter'ы сопоставляют их
 * с проверками доступа. Домен ничего не знает про Symfony.
 */
enum Role: string
{
    case Sender = 'sender';
    case Courier = 'courier';
    case Dispatcher = 'dispatcher';
    case Admin = 'admin';

    /**
     * Имя роли для системы безопасности.
     */
    public function securityRole(): string
    {
        return 'ROLE_'.strtoupper($this->value);
    }

    /**
     * Может ли роль менять собственные данные через профиль.
     *
     * Отправитель управляет телефоном, компанией и адресом по умолчанию;
     * курьеру доступно только имя. Диспетчер и администратор личного
     * профиля не имеют.
     */
    public function canEditOwnProfile(): bool
    {
        return self::Sender === $this || self::Courier === $this;
    }

    /**
     * Доменные права роли. Используются Voter'ами начиная с этапа прав доступа.
     *
     * @return list<string>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Sender => ['order.create', 'order.cancel_own', 'order.view_own', 'profile.update_own'],
            self::Courier => ['shift.manage_own', 'assignment.accept', 'assignment.progress'],
            self::Dispatcher => ['order.assign', 'order.view_any', 'courier.view_any'],
            self::Admin => ['*'],
        };
    }
}
