<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Entity\Tracking;

use App\Infrastructure\Persistence\Doctrine\Entity\Dispatch\AssignmentRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Order\OrderRecord;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Геоточка маршрута (FR-TRK-101…107).
 *
 * Таблица только для добавления: на уровне схемы это держит триггер, на уровне
 * кода — слушатель Doctrine. BRIN по времени рассчитан на растущую ленту,
 * обычный индекс по назначению отдаёт последнюю точку без сортировки.
 */
#[ORM\Entity]
#[ORM\Table(name: 'tracking_points')]
#[ORM\Index(name: 'idx_tracking_points_assignment_recorded', columns: ['assignment_id', 'recorded_at'])]
#[ORM\Index(name: 'idx_tracking_points_recorded_brin', columns: ['recorded_at'], options: ['using' => 'brin'])]
#[ORM\Index(name: 'idx_tracking_points_order_recorded', columns: ['order_id', 'recorded_at'])]
class TrackingPointRecord
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: AssignmentRecord::class)]
    #[ORM\JoinColumn(name: 'assignment_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private AssignmentRecord $assignment;

    #[ORM\ManyToOne(targetEntity: OrderRecord::class)]
    #[ORM\JoinColumn(name: 'order_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private OrderRecord $order;

    #[ORM\ManyToOne(targetEntity: UserRecord::class)]
    #[ORM\JoinColumn(name: 'courier_id', referencedColumnName: 'id', nullable: false, onDelete: 'RESTRICT')]
    private UserRecord $courier;

    #[ORM\Column(type: Types::DECIMAL, precision: 9, scale: 6)]
    private string $latitude;

    #[ORM\Column(type: Types::DECIMAL, precision: 9, scale: 6)]
    private string $longitude;

    #[ORM\Column(length: 16)]
    private string $source;

    #[ORM\Column(name: 'recorded_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $recordedAt;

    #[ORM\Column(name: 'created_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        Uuid $id,
        AssignmentRecord $assignment,
        OrderRecord $order,
        UserRecord $courier,
        string $latitude,
        string $longitude,
        string $source,
        \DateTimeImmutable $recordedAt,
    ) {
        $this->id = $id;
        $this->assignment = $assignment;
        $this->order = $order;
        $this->courier = $courier;
        $this->latitude = $latitude;
        $this->longitude = $longitude;
        $this->source = $source;
        $this->recordedAt = $recordedAt;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function assignment(): AssignmentRecord
    {
        return $this->assignment;
    }

    public function order(): OrderRecord
    {
        return $this->order;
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

    public function source(): string
    {
        return $this->source;
    }

    public function recordedAt(): \DateTimeImmutable
    {
        return $this->recordedAt;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
