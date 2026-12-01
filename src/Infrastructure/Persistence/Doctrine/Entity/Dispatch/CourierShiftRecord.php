<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Entity\Dispatch;

use App\Infrastructure\Persistence\Doctrine\Entity\Geography\ZoneRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Смена курьера: период и необязательное ограничение зоной (FR-DSP-101…104).
 *
 * Пересечения проверяет домен; на уровне базы в этом пункте только обычные
 * индексы поиска открытой смены. Ограничение непересечения (`EXCLUDE`) —
 * пункт 21 плана.
 */
#[ORM\Entity]
#[ORM\Table(name: 'courier_shifts')]
#[ORM\Index(name: 'idx_courier_shifts_courier_ended', columns: ['courier_id', 'ended_at'])]
#[ORM\Index(name: 'idx_courier_shifts_started', columns: ['started_at'])]
#[ORM\HasLifecycleCallbacks]
class CourierShiftRecord
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: UserRecord::class)]
    #[ORM\JoinColumn(name: 'courier_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private UserRecord $courier;

    #[ORM\ManyToOne(targetEntity: ZoneRecord::class)]
    #[ORM\JoinColumn(name: 'zone_id', referencedColumnName: 'id', nullable: true, onDelete: 'RESTRICT')]
    private ?ZoneRecord $zone;

    #[ORM\Column(name: 'started_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $startedAt;

    #[ORM\Column(name: 'ended_at', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $endedAt;

    #[ORM\Column(name: 'created_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    public function __construct(
        Uuid $id,
        UserRecord $courier,
        \DateTimeImmutable $startedAt,
        ?ZoneRecord $zone = null,
        ?\DateTimeImmutable $endedAt = null,
    ) {
        $this->id = $id;
        $this->courier = $courier;
        $this->startedAt = $startedAt;
        $this->zone = $zone;
        $this->endedAt = $endedAt;
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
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

    public function courier(): UserRecord
    {
        return $this->courier;
    }

    public function zone(): ?ZoneRecord
    {
        return $this->zone;
    }

    public function startedAt(): \DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function endedAt(): ?\DateTimeImmutable
    {
        return $this->endedAt;
    }

    public function isOpen(): bool
    {
        return null === $this->endedAt;
    }

    /**
     * Закрытие смены: единственная точка записи окончания.
     */
    public function close(\DateTimeImmutable $endedAt): void
    {
        $this->endedAt = $endedAt;
    }
}
