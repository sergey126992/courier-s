<?php

declare(strict_types=1);

namespace App\Factory\Dispatch;

use App\Domain\Dispatch\AssignmentStatus;
use App\Domain\Dispatch\SelectionStrategyKey;
use App\Domain\Identity\Role;
use App\Factory\Identity\UserFactory;
use App\Factory\Order\OrderFactory;
use App\Infrastructure\Persistence\Doctrine\Entity\Dispatch\AssignmentRecord;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Фабрика назначений курьера на заказ.
 *
 * По умолчанию назначение активно и подобрано правилом «ближайший».
 * Ограничение базы «одно активное назначение на курьера» соблюдается
 * автоматически: фабрика создаёт отдельного курьера на каждую строку.
 *
 * @extends PersistentObjectFactory<AssignmentRecord>
 */
final class AssignmentFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return AssignmentRecord::class;
    }

    protected function defaults(): array
    {
        return [
            'id' => Uuid::v7(),
            'order' => OrderFactory::new(),
            'courier' => UserFactory::new(['role' => Role::Courier]),
            'status' => AssignmentStatus::Assigned->value,
            'strategy' => SelectionStrategyKey::NEAREST,
            'distanceToPickupKm' => '1.500',
            'assignedAt' => new \DateTimeImmutable('-30 minutes'),
        ];
    }
}
