<?php

declare(strict_types=1);

namespace App\Factory\Tracking;

use App\Domain\Identity\Role;
use App\Factory\Identity\UserFactory;
use App\Infrastructure\Persistence\Doctrine\Entity\Dispatch\CourierLastPositionRecord;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Фабрика последней позиции курьера.
 *
 * Одна строка на курьера: позиция заменяется, а не добавляется. Позиция нужна
 * правилам подбора, поэтому в демо-наборе она есть у курьеров без назначения.
 *
 * @extends PersistentObjectFactory<CourierLastPositionRecord>
 */
final class CourierLastPositionFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return CourierLastPositionRecord::class;
    }

    protected function defaults(): array
    {
        return [
            'id' => Uuid::v7(),
            'courier' => UserFactory::new(['role' => Role::Courier]),
            'latitude' => '55.757600',
            'longitude' => '37.605400',
            'recordedAt' => new \DateTimeImmutable('-5 minutes'),
        ];
    }
}
