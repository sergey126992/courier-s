<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Entity\Geography;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Запись района, покрытого зоной обслуживания.
 *
 * Район — уточнение к зоне: по нему видно, какие части города обслуживаются.
 * Решение о попадании адреса в зону принимается по границе зоны, поэтому
 * район не влияет на выбор зоны.
 */
#[ORM\Entity]
#[ORM\Table(name: 'service_areas')]
#[ORM\UniqueConstraint(name: 'uniq_service_areas_zone_district', columns: ['zone_id', 'district'])]
#[ORM\Index(name: 'idx_service_areas_zone', columns: ['zone_id'])]
#[ORM\HasLifecycleCallbacks]
class ServiceAreaRecord
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: ZoneRecord::class)]
    #[ORM\JoinColumn(name: 'zone_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private ZoneRecord $zone;

    #[ORM\Column(length: 120)]
    private string $district;

    /**
     * @var array<string, mixed>
     */
    #[ORM\Column(type: Types::JSONB)]
    private array $boundary;

    #[ORM\Column(name: 'is_active')]
    private bool $isActive;

    #[ORM\Column(name: 'created_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    /**
     * @param array<string, mixed> $boundary
     */
    public function __construct(
        Uuid $id,
        ZoneRecord $zone,
        string $district,
        array $boundary,
        bool $isActive = true,
    ) {
        $this->id = $id;
        $this->zone = $zone;
        $this->district = $district;
        $this->boundary = $boundary;
        $this->isActive = $isActive;
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
    }

    #[ORM\PreUpdate]
    public function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function zone(): ZoneRecord
    {
        return $this->zone;
    }

    public function district(): string
    {
        return $this->district;
    }

    /**
     * @return array<string, mixed>
     */
    public function boundary(): array
    {
        return $this->boundary;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }
}
