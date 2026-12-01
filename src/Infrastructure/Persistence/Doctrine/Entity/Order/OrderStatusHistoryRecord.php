<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Entity\Order;

use App\Domain\Order\OrderStatus;
use App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Запись истории статусов заказа.
 *
 * Таблица только для добавления: изменение и удаление строк запрещены
 * слушателем Doctrine (FR-ORD-126). Автор перехода — пользователь, если
 * действие инициировано человеком; системные переходы оставляют его пустым.
 */
#[ORM\Entity]
#[ORM\Table(name: 'order_status_history')]
#[ORM\Index(name: 'idx_order_status_history_order_occurred', columns: ['order_id', 'occurred_at'])]
#[ORM\Index(name: 'idx_order_status_history_occurred_brin', columns: ['occurred_at'], options: ['using' => 'brin'])]
class OrderStatusHistoryRecord
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: OrderRecord::class)]
    #[ORM\JoinColumn(name: 'order_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private OrderRecord $order;

    #[ORM\Column(name: 'from_status', length: 20, nullable: true)]
    private ?string $fromStatus;

    #[ORM\Column(name: 'to_status', length: 20)]
    private string $toStatus;

    #[ORM\ManyToOne(targetEntity: UserRecord::class)]
    #[ORM\JoinColumn(name: 'author_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?UserRecord $author;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $reason;

    #[ORM\Column(name: 'occurred_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $occurredAt;

    public function __construct(
        Uuid $id,
        OrderRecord $order,
        ?OrderStatus $from,
        OrderStatus $to,
        ?UserRecord $author,
        \DateTimeImmutable $occurredAt,
        ?string $reason = null,
    ) {
        $this->id = $id;
        $this->order = $order;
        $this->fromStatus = $from?->value;
        $this->toStatus = $to->value;
        $this->author = $author;
        $this->occurredAt = $occurredAt;
        $this->reason = $reason;
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function order(): OrderRecord
    {
        return $this->order;
    }

    public function fromStatus(): ?OrderStatus
    {
        return null === $this->fromStatus ? null : OrderStatus::from($this->fromStatus);
    }

    public function toStatus(): OrderStatus
    {
        return OrderStatus::from($this->toStatus);
    }

    public function authorId(): ?string
    {
        return $this->author?->id()->toRfc4122();
    }

    public function reason(): ?string
    {
        return $this->reason;
    }

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
