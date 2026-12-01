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
 * Последняя позиция по назначению (FR-TRK-111).
 *
 * Одна строка на назначение: обновляется вставкой с заменой, а не новой
 * строкой, поэтому число записей не растёт вместе с числом точек.
 */
#[ORM\Entity]
#[ORM\Table(name: 'assignment_positions')]
#[ORM\UniqueConstraint(name: 'uniq_assignment_positions_assignment', columns: ['assignment_id'])]
#[ORM\Index(name: 'idx_assignment_positions_order', columns: ['order_id'])]
#[ORM\Index(name: 'idx_assignment_positions_courier', columns: ['courier_id'])]
class AssignmentPositionRecord
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\OneToOne(targetEntity: AssignmentRecord::class)]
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

    #[ORM\Column(name: 'recorded_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $recordedAt;

    public function __construct(
        Uuid $id,
        AssignmentRecord $assignment,
        OrderRecord $order,
        UserRecord $courier,
        string $latitude,
        string $longitude,
        \DateTimeImmutable $recordedAt,
    ) {
        $this->id = $id;
        $this->assignment = $assignment;
        $this->order = $order;
        $this->courier = $courier;
        $this->latitude = $latitude;
        $this->longitude = $longitude;
        $this->recordedAt = $recordedAt;
    }

    public function assignment(): AssignmentRecord
    {
        return $this->assignment;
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
}
