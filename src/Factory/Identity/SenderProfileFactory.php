<?php

declare(strict_types=1);

namespace App\Factory\Identity;

use App\Domain\Identity\Role;
use App\Infrastructure\Persistence\Doctrine\Entity\Identity\SenderProfileRecord;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Фабрика профилей отправителей.
 *
 * Контакты (телефон, компания, адрес по умолчанию) не входят в конструктор
 * записи: их задаёт сценарий профиля, поэтому фабрика создаёт пустой профиль,
 * а тест или история дополняют его тем же путём, что и приложение.
 *
 * @extends PersistentObjectFactory<SenderProfileRecord>
 */
final class SenderProfileFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return SenderProfileRecord::class;
    }

    protected function defaults(): array
    {
        return [
            'id' => Uuid::v7(),
            'user' => UserFactory::new(['role' => Role::Sender]),
        ];
    }
}
