<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Entity\Dispatch;

use App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Последняя известная позиция курьера.
 *
 * Нужна правилам подбора: «ближайший» и «лучший ETA» сравнивают расстояние
 * от курьера до точки забора. Запись позиций появляется в трекинге (пункт 22);
 * здесь таблица нужна, чтобы подбор не зависел от будущего пункта.
 */
#[ORM\Entity]
#[ORM\Table(name: 'courier_last_positions')]
#[ORM\UniqueConstraint(name: 'uniq_courier_last_positions_courier', columns: ['courier_id'])]
class CourierLastPositionRecord
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\OneToOne(targetEntity: UserRecord::class)]
    #[ORM\JoinColumn(name: 'courier_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private UserRecord $courier;

    #[ORM\Column(type: Types::DECIMAL, precision: 9, scale: 6)]
    private string $latitude;

    #[ORM\Column(type: Types::DECIMAL, precision: 9, scale: 6)]
    private string $longitude;

    #[ORM\Column(name: 'recorded_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $recordedAt;

    public function __construct(
        Uuid $id,
        UserRecord $courier,
        string $latitude,
        string $longitude,
        \DateTimeImmutable $recordedAt,
    ) {
        $this->id = $id;
        $this->courier = $courier;
        $this->latitude = $latitude;
        $this->longitude = $longitude;
        $this->recordedAt = $recordedAt;
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function courier(): UserRecord
    {
        return $this->courier;
    }

    public function latitude(): string
    {
        return $this->latitude;
    }

    public function longitude(): string
    {
        return $this->longitude;
    }

    public function recordedAt(): \DateTimeImmutable
    {
        return $this->recordedAt;
    }

    public function moveTo(string $latitude, string $longitude, \DateTimeImmutable $recordedAt): void
    {
        $this->latitude = $latitude;
        $this->longitude = $longitude;
        $this->recordedAt = $recordedAt;
    }
}
