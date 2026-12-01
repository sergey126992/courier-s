<?php

declare(strict_types=1);

namespace App\Factory\Dispatch;

use App\Domain\Identity\Role;
use App\Domain\Identity\TransportType;
use App\Factory\Identity\UserFactory;
use App\Infrastructure\Persistence\Doctrine\Entity\Dispatch\CourierProfileRecord;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Фабрика профилей курьеров: транспорт и признак активности.
 *
 * По умолчанию курьер пеший и активный — самое простое допустимое состояние.
 * Вид лёгкого транспорта задаётся явно там, где он важен (демо-набор, тесты
 * подбора).
 *
 * @extends PersistentObjectFactory<CourierProfileRecord>
 */
final class CourierProfileFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return CourierProfileRecord::class;
    }

    protected function defaults(): array
    {
        return [
            'id' => Uuid::v7(),
            'user' => UserFactory::new(['role' => Role::Courier]),
            'transportType' => TransportType::OnFoot->value,
            'lightTransportKind' => null,
            'isActive' => true,
        ];
    }
}
