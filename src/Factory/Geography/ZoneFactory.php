<?php

declare(strict_types=1);

namespace App\Factory\Geography;

use App\Infrastructure\Persistence\Doctrine\Entity\Geography\ZoneRecord;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Фабрика зон обслуживания для демонстрационных данных и тестов.
 *
 * @extends PersistentObjectFactory<ZoneRecord>
 */
final class ZoneFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return ZoneRecord::class;
    }

    protected function defaults(): array
    {
        return [
            'id' => Uuid::v7(),
            'code' => self::faker()->unique()->lexify('zone-????'),
            'name' => self::faker()->city(),
            'boundary' => DemoGeometry::square(55.75, 37.62, 0.02, 0.03),
            'baseFeeAmount' => 14900,
            'currency' => 'RUB',
            'isActive' => true,
        ];
    }
}
