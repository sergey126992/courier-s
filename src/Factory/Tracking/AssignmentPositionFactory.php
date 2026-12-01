<?php

declare(strict_types=1);

namespace App\Factory\Tracking;

use App\Domain\Identity\Role;
use App\Factory\Dispatch\AssignmentFactory;
use App\Factory\Identity\UserFactory;
use App\Factory\Order\OrderFactory;
use App\Infrastructure\Persistence\Doctrine\Entity\Tracking\AssignmentPositionRecord;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Фабрика последней позиции по назначению.
 *
 * Одна строка на назначение: она заменяется при каждой новой геоточке.
 * В демо-наборе позиция есть у активного назначения — её и видят карточка
 * заказа и трекинг.
 *
 * @extends PersistentObjectFactory<AssignmentPositionRecord>
 */
final class AssignmentPositionFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return AssignmentPositionRecord::class;
    }

    protected function defaults(): array
    {
        return [
            'id' => Uuid::v7(),
            'assignment' => AssignmentFactory::new(),
            'order' => OrderFactory::new(),
            'courier' => UserFactory::new(['role' => Role::Courier]),
            'latitude' => '55.757600',
            'longitude' => '37.605400',
            'recordedAt' => new \DateTimeImmutable('-10 minutes'),
        ];
    }
}
