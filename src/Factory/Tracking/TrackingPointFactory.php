<?php

declare(strict_types=1);

namespace App\Factory\Tracking;

use App\Domain\Identity\Role;
use App\Domain\Tracking\TrackingPointSource;
use App\Factory\Dispatch\AssignmentFactory;
use App\Factory\Identity\UserFactory;
use App\Factory\Order\OrderFactory;
use App\Infrastructure\Persistence\Doctrine\Entity\Tracking\TrackingPointRecord;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Фабрика геоточек маршрута.
 *
 * Лента геоточек только пополняется: строки не меняются и не удаляются,
 * поэтому фабрика создаёт отдельную точку на каждый вызов. Если нужен
 * согласованный набор, назначение, заказ и курьера передают явно.
 *
 * @extends PersistentObjectFactory<TrackingPointRecord>
 */
final class TrackingPointFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return TrackingPointRecord::class;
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
            'source' => TrackingPointSource::Courier->value,
            'recordedAt' => new \DateTimeImmutable('-10 minutes'),
        ];
    }
}
