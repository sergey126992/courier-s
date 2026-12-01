<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository\Geography;

use App\Application\Geography\Port\ZoneRepository;
use App\Application\Geography\ZoneView;
use App\Domain\Geography\ServiceArea;
use App\Domain\Geography\Zone;
use App\Domain\Pricing\Money;
use App\Infrastructure\Persistence\Doctrine\Entity\Geography\ServiceAreaRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Geography\ZoneRecord;
use App\Infrastructure\Persistence\Doctrine\Mapper\Geography\PolygonMapper;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Реализация порта зон обслуживания на Doctrine.
 *
 * Доменные объекты восстанавливаются маппером: домен не знает ни про записи,
 * ни про `jsonb`. Список для интерфейса читается двумя запросами (зоны и их
 * районы), без ленивых связей и без N+1.
 */
final readonly class DoctrineZoneRepository implements ZoneRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function findActive(): array
    {
        $records = $this->entityManager->createQueryBuilder()
            ->select('z')
            ->from(ZoneRecord::class, 'z')
            ->where('z.isActive = true')
            ->orderBy('z.code', 'ASC')
            ->getQuery()
            ->getResult();

        $zones = [];

        foreach ($records as $record) {
            $zones[] = self::toZone($record);
        }

        return $zones;
    }

    public function readAll(): array
    {
        $records = $this->entityManager->createQueryBuilder()
            ->select('z')
            ->from(ZoneRecord::class, 'z')
            ->orderBy('z.code', 'ASC')
            ->getQuery()
            ->getResult();

        $districts = $this->districtsByZone();

        $views = [];

        foreach ($records as $record) {
            $views[] = new ZoneView(
                $record->code(),
                $record->name(),
                PolygonMapper::toStorage(self::toZone($record)->boundary()),
                $record->baseFeeAmount(),
                $record->currency(),
                $record->isActive(),
                $districts[$record->code()] ?? [],
            );
        }

        return $views;
    }

    /**
     * Действующие районы, сгруппированные по коду зоны.
     *
     * @return array<string, list<string>>
     */
    private function districtsByZone(): array
    {
        $records = $this->entityManager->createQueryBuilder()
            ->select('a')
            ->addSelect('z')
            ->from(ServiceAreaRecord::class, 'a')
            ->join('a.zone', 'z')
            ->where('a.isActive = true')
            ->orderBy('a.district', 'ASC')
            ->getQuery()
            ->getResult();

        $grouped = [];

        foreach ($records as $record) {
            $area = self::toServiceArea($record);
            $grouped[$area->zoneCode()][] = $area->district();
        }

        return $grouped;
    }

    private static function toZone(ZoneRecord $record): Zone
    {
        return new Zone(
            $record->code(),
            $record->name(),
            PolygonMapper::toDomain($record->boundary()),
            Money::fromMinor($record->baseFeeAmount(), $record->currency()),
            $record->isActive(),
        );
    }

    private static function toServiceArea(ServiceAreaRecord $record): ServiceArea
    {
        return new ServiceArea(
            $record->zone()->code(),
            $record->district(),
            PolygonMapper::toDomain($record->boundary()),
            $record->isActive(),
        );
    }
}
