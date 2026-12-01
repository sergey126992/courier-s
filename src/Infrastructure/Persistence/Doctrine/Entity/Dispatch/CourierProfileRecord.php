<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Entity\Dispatch;

use App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Профиль курьера: транспорт и признак активности (FR-IDN-304…306).
 *
 * Признак активности — единственный «статический» флаг: доступность курьера
 * вычисляется из смены и активного назначения, а не хранится отдельным полем.
 */
#[ORM\Entity]
#[ORM\Table(name: 'courier_profiles')]
#[ORM\UniqueConstraint(name: 'uniq_courier_profiles_user', columns: ['user_id'])]
#[ORM\Index(name: 'idx_courier_profiles_transport', columns: ['transport_type', 'is_active'])]
#[ORM\HasLifecycleCallbacks]
class CourierProfileRecord
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\OneToOne(targetEntity: UserRecord::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private UserRecord $user;

    #[ORM\Column(name: 'transport_type', length: 20)]
    private string $transportType;

    #[ORM\Column(name: 'light_transport_kind', length: 20, nullable: true)]
    private ?string $lightTransportKind;

    #[ORM\Column(name: 'is_active')]
    private bool $isActive;

    #[ORM\Column(name: 'created_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    public function __construct(
        Uuid $id,
        UserRecord $user,
        string $transportType,
        ?string $lightTransportKind,
        bool $isActive = true,
    ) {
        $this->id = $id;
        $this->user = $user;
        $this->transportType = $transportType;
        $this->lightTransportKind = $lightTransportKind;
        $this->isActive = $isActive;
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

    public function user(): UserRecord
    {
        return $this->user;
    }

    public function transportType(): string
    {
        return $this->transportType;
    }

    public function lightTransportKind(): ?string
    {
        return $this->lightTransportKind;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }
}
