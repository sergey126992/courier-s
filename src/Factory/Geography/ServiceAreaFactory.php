<?php

declare(strict_types=1);

namespace App\Factory\Geography;

use App\Infrastructure\Persistence\Doctrine\Entity\Geography\ServiceAreaRecord;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Фабрика районов внутри зоны обслуживания.
 *
 * @extends PersistentObjectFactory<ServiceAreaRecord>
 */
final class ServiceAreaFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return ServiceAreaRecord::class;
    }

    protected function defaults(): array
    {
        return [
            'id' => Uuid::v7(),
            'zone' => ZoneFactory::new(),
            'district' => self::faker()->city(),
            'boundary' => DemoGeometry::square(55.75, 37.62, 0.01, 0.01),
            'isActive' => true,
        ];
    }
}
