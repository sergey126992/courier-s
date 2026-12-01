<?php

declare(strict_types=1);

namespace App\Factory\Dispatch;

use App\Domain\Identity\Role;
use App\Factory\Identity\UserFactory;
use App\Infrastructure\Persistence\Doctrine\Entity\Dispatch\CourierShiftRecord;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Фабрика смен курьеров.
 *
 * По умолчанию смена открыта и началась час назад: так курьер сразу виден
 * подбору. Закрытая смена задаётся явным `endedAt`.
 *
 * @extends PersistentObjectFactory<CourierShiftRecord>
 */
final class CourierShiftFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return CourierShiftRecord::class;
    }

    protected function defaults(): array
    {
        return [
            'id' => Uuid::v7(),
            'courier' => UserFactory::new(['role' => Role::Courier]),
            'startedAt' => new \DateTimeImmutable('-1 hour'),
            'zone' => null,
            'endedAt' => null,
        ];
    }
}
