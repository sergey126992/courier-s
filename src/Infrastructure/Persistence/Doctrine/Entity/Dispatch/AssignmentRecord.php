<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Entity\Dispatch;

use App\Domain\Dispatch\AssignmentStatus;
use App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Order\OrderRecord;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Строка назначения курьера на заказ (FR-DSP-131…139).
 *
 * Одна строка — одна попытка. Переназначение создаёт новую строку, прежняя
 * остаётся как есть: история попыток не перезаписывается.
 */
#[ORM\Entity]
#[ORM\Table(name: 'assignments')]
#[ORM\UniqueConstraint(name: 'uniq_assignments_notifier_id', columns: ['notifier_id'])]
#[ORM\Index(name: 'idx_assignments_order_status', columns: ['order_id', 'status'])]
#[ORM\Index(name: 'idx_assignments_courier_status', columns: ['courier_id', 'status'])]
#[ORM\Index(name: 'idx_assignments_assigned', columns: ['assigned_at'])]
#[ORM\HasLifecycleCallbacks]
class AssignmentRecord
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    /**
     * Числовой псевдоидентификатор назначения для сервиса оповещений.
     *
     * Схемы v1 требуют `assignment_id` целым числом; значение выдаёт
     * последовательность в базе, из PHP колонка не пишется.
     *
     * Колонку заполняет база (DEFAULT nextval), PHP её только читает.
     */
    #[ORM\Column(
        name: 'notifier_id',
        type: Types::BIGINT,
        insertable: false,
        updatable: false,
        options: ['default' => "nextval('assignment_notifier_seq'::regclass)"],
    )]
    // @phpstan-ignore property.onlyRead (значение выдаёт DEFAULT nextval в базе)
    private int $notifierId;

    #[ORM\ManyToOne(targetEntity: OrderRecord::class)]
    #[ORM\JoinColumn(name: 'order_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private OrderRecord $order;

    #[ORM\ManyToOne(targetEntity: UserRecord::class)]
    #[ORM\JoinColumn(name: 'courier_id', referencedColumnName: 'id', nullable: false, onDelete: 'RESTRICT')]
    private UserRecord $courier;

    #[ORM\Column(length: 16)]
    private string $status;

    #[ORM\Column(length: 32)]
    private string $strategy;

    #[ORM\Column(name: 'distance_to_pickup_km', type: Types::DECIMAL, precision: 8, scale: 3, nullable: true)]
    private ?string $distanceToPickupKm;

    #[ORM\Column(name: 'assigned_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $assignedAt;

    #[ORM\Column(name: 'created_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    public function __construct(
        Uuid $id,
        OrderRecord $order,
        UserRecord $courier,
        string $status,
        string $strategy,
        ?string $distanceToPickupKm,
        \DateTimeImmutable $assignedAt,
    ) {
        $this->id = $id;
        $this->order = $order;
        $this->courier = $courier;
        $this->status = $status;
        $this->strategy = $strategy;
        $this->distanceToPickupKm = $distanceToPickupKm;
        $this->assignedAt = $assignedAt;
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

    public function order(): OrderRecord
    {
        return $this->order;
    }

    public function courier(): UserRecord
    {
        return $this->courier;
    }

    public function status(): string
    {
        return $this->status;
    }

    /**
     * Текущее место в workflow назначения (FR-DSP-141…149).
     */
    public function getAssignmentStatus(): AssignmentStatus
    {
        return AssignmentStatus::from($this->status);
    }

    /**
     * Отметка нового статуса. Вызывается только слоем Workflow: прямых
     * присваиваний статуса назначения в коде нет.
     *
     * @param array<string, mixed> $context
     */
    public function setAssignmentStatus(AssignmentStatus $status, array $context = []): void
    {
        if ($this->getAssignmentStatus() === $status) {
            return;
        }

        $this->status = $status->value;
    }

    public function strategy(): string
    {
        return $this->strategy;
    }

    public function distanceToPickupKm(): ?string
    {
        return $this->distanceToPickupKm;
    }

    public function assignedAt(): \DateTimeImmutable
    {
        return $this->assignedAt;
    }
}
