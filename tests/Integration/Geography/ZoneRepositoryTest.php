<?php

declare(strict_types=1);

namespace App\Tests\Integration\Geography;

use App\Application\Geography\Port\ZoneRepository;
use App\Domain\Geography\Coordinates;
use App\Infrastructure\Persistence\Doctrine\Entity\Geography\ServiceAreaRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Geography\ZoneRecord;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * Хранилище зон: полигон переживает сохранение и чтение без потерь,
 * а районы группируются по зоне одним запросом.
 */
final class ZoneRepositoryTest extends KernelTestCase
{
    #[Test]
    public function itRoundTripsBoundaryWithoutLoss(): void
    {
        self::bootKernel();

        $boundary = $this->square(55.745, 37.610, 55.760, 37.635);
        $this->createZone('center', $boundary);

        $zones = $this->repository()->findActive();

        self::assertCount(1, $zones);
        self::assertSame($boundary, $zones[0]->boundary()->toGeoJson(), 'Граница вернулась без изменений.');
        self::assertTrue($zones[0]->contains(new Coordinates(55.7500, 37.6200)));
    }

    #[Test]
    public function itReturnsAllZonesWithDistricts(): void
    {
        self::bootKernel();

        $zone = $this->createZone('center', $this->square(55.745, 37.610, 55.760, 37.635));
        $this->createArea($zone, 'Тверской', $this->square(55.755, 37.605, 55.760, 37.615));
        $this->createArea($zone, 'Арбат', $this->square(55.745, 37.595, 55.750, 37.605));
        $this->createZone('north', $this->square(55.780, 37.560, 55.820, 37.640), false);

        $views = $this->repository()->readAll();

        self::assertCount(2, $views);
        self::assertSame('center', $views[0]->code);
        self::assertSame(['Арбат', 'Тверской'], $views[0]->districts);
        self::assertTrue($views[0]->isActive);
        self::assertSame(14900, $views[0]->baseFeeAmount);
        self::assertSame('RUB', $views[0]->currency);
        self::assertFalse($views[1]->isActive, 'Деактивированная зона остаётся видимой в истории.');
        self::assertSame([], $views[1]->districts);
    }

    #[Test]
    public function itReturnsOnlyActiveZonesForResolution(): void
    {
        self::bootKernel();

        $this->createZone('center', $this->square(55.745, 37.610, 55.760, 37.635));
        $this->createZone('north', $this->square(55.780, 37.560, 55.820, 37.640), false);

        $codes = array_map(static fn (\App\Domain\Geography\Zone $zone): string => $zone->code(), $this->repository()->findActive());

        self::assertSame(['center'], $codes);
    }

    #[Test]
    public function itStoresBoundaryWithGinIndex(): void
    {
        self::bootKernel();

        $indexDefinition = (string) $this->connection()->fetchOne(
            "SELECT indexdef FROM pg_indexes WHERE tablename = 'zones' AND indexname = 'idx_zones_boundary_gin'",
        );

        self::assertStringContainsString('USING gin', $indexDefinition);
    }

    #[Test]
    public function itKeepsJsonbTypeForBoundary(): void
    {
        self::bootKernel();

        $dataType = (string) $this->connection()->fetchOne(
            "SELECT data_type FROM information_schema.columns WHERE table_name = 'zones' AND column_name = 'boundary'",
        );

        self::assertSame('jsonb', $dataType);
    }

    /**
     * @param array<string, mixed> $boundary
     */
    private function createZone(string $code, array $boundary, bool $isActive = true): ZoneRecord
    {
        $manager = $this->entityManager();
        $record = new ZoneRecord(Uuid::v7(), $code, 'Зона '.$code, $boundary, 14900, 'RUB', $isActive);
        $manager->persist($record);
        $manager->flush();

        return $record;
    }

    /**
     * @param array<string, mixed> $boundary
     */
    private function createArea(ZoneRecord $zone, string $district, array $boundary): void
    {
        $manager = $this->entityManager();
        $manager->persist(new ServiceAreaRecord(Uuid::v7(), $zone, $district, $boundary));
        $manager->flush();
    }

    /**
     * @return array<string, mixed>
     */
    private function square(float $minLatitude, float $minLongitude, float $maxLatitude, float $maxLongitude): array
    {
        return [
            'type' => 'Polygon',
            'coordinates' => [[
                [$minLongitude, $minLatitude],
                [$minLongitude, $maxLatitude],
                [$maxLongitude, $maxLatitude],
                [$maxLongitude, $minLatitude],
                [$minLongitude, $minLatitude],
            ]],
        ];
    }

    private function repository(): ZoneRepository
    {
        $repository = self::getContainer()->get(ZoneRepository::class);
        self::assertInstanceOf(ZoneRepository::class, $repository);

        return $repository;
    }

    private function entityManager(): EntityManagerInterface
    {
        $manager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $manager);

        return $manager;
    }

    private function connection(): Connection
    {
        return $this->entityManager()->getConnection();
    }
}
