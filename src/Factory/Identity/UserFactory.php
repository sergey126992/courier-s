<?php

declare(strict_types=1);

namespace App\Factory\Identity;

use App\Domain\Identity\Role;
use App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Фабрика пользователей для демонстрационных данных и тестов.
 *
 * Почта создаётся уже подтверждённой: набор нужен рабочим сразу, а письмо
 * подтверждения в демонстрации не участвует. Пароль по умолчанию совпадает
 * с паролем демонстрационных учётных записей, а хеш считается один раз за
 * процесс — стоимость хеширования не должна замедлять тесты и наполнение.
 *
 * @extends PersistentObjectFactory<UserRecord>
 */
final class UserFactory extends PersistentObjectFactory
{
    /**
     * Пароль учётных записей по умолчанию: тот же, что у демо-набора.
     */
    public const string DEFAULT_PASSWORD = 'password';

    public static function class(): string
    {
        return UserRecord::class;
    }

    protected function defaults(): array
    {
        return [
            'id' => Uuid::v7(),
            'email' => self::faker()->unique()->safeEmail(),
            'passwordHash' => self::defaultPasswordHash(),
            'name' => self::faker()->name(),
            'role' => Role::Sender,
        ];
    }

    /**
     * Хеш пароля по умолчанию: считается один раз за процесс.
     *
     * Статическая переменная функции вместо свойства класса: значение не
     * является состоянием фабрики, а кеш нужен только чтобы не платить за
     * хеширование на каждой записи.
     */
    private static function defaultPasswordHash(): string
    {
        static $hash = null;

        return $hash ??= password_hash(self::DEFAULT_PASSWORD, \PASSWORD_DEFAULT);
    }

    protected function initialize(): static
    {
        return $this->afterInstantiate(static function (UserRecord $user): void {
            // Подтверждение почты — часть набора, а не отдельный шаг сценария.
            $user->markEmailVerified(new \DateTimeImmutable());
        });
    }
}
