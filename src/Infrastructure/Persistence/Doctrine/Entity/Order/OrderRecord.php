<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Entity\Order;

use App\Domain\Order\OrderStatus;
use App\Infrastructure\Persistence\Doctrine\Entity\Geography\ZoneRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Запись заказа на доставку.
 *
 * Адреса, посылка и разбивка цены хранятся структурами `jsonb`, деньги —
 * целыми минорными единицами, время — `timestamptz`. Статус — строковое поле
 * с ограничением допустимых значений; менять его можно только через Workflow
 * (`setOrderStatus` — единственная точка записи).
 *
 * `version` включает оптимистичную блокировку: параллельная смена статуса
 * курьером и диспетчером даёт конфликт, а не тихую перезапись.
 */
#[ORM\Entity]
#[ORM\Table(name: 'orders')]
#[ORM\UniqueConstraint(name: 'uniq_orders_number', columns: ['number'])]
#[ORM\UniqueConstraint(name: 'uniq_orders_notifier_id', columns: ['notifier_id'])]
#[ORM\UniqueConstraint(name: 'uniq_orders_tracking_code', columns: ['tracking_code'])]
#[ORM\Index(name: 'idx_orders_sender_created', columns: ['sender_id', 'created_at'])]
#[ORM\Index(name: 'idx_orders_status_created', columns: ['status', 'created_at'])]
#[ORM\Index(name: 'idx_orders_transport_status', columns: ['transport_type', 'status'])]
#[ORM\HasLifecycleCallbacks]
class OrderRecord
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    /**
     * Числовой псевдоидентификатор заказа для сервиса оповещений (контракты v1).
     *
     * Колонка заполняется последовательностью в базе и из PHP не пишется:
     * значение читает порт уведомлений, а не сценарии заказа.
     *
     * Колонку заполняет база (DEFAULT nextval), PHP её только читает.
     */
    #[ORM\Column(
        name: 'notifier_id',
        type: Types::BIGINT,
        insertable: false,
        updatable: false,
        options: ['default' => "nextval('order_notifier_seq'::regclass)"],
    )]
    // @phpstan-ignore property.onlyRead (значение выдаёт DEFAULT nextval в базе)
    private int $notifierId;

    #[ORM\Column(length: 16)]
    private string $number;

    #[ORM\Column(name: 'tracking_code', length: 40)]
    private string $trackingCode;

    #[ORM\ManyToOne(targetEntity: UserRecord::class)]
    #[ORM\JoinColumn(name: 'sender_id', referencedColumnName: 'id', nullable: false, onDelete: 'RESTRICT')]
    private UserRecord $sender;

    #[ORM\ManyToOne(targetEntity: ZoneRecord::class)]
    #[ORM\JoinColumn(name: 'zone_id', referencedColumnName: 'id', nullable: false, onDelete: 'RESTRICT')]
    private ZoneRecord $zone;

    #[ORM\Column(length: 20)]
    private string $status;

    #[ORM\Column(name: 'transport_type', length: 20)]
    private string $transportType;

    #[ORM\Column(name: 'light_transport_kind', length: 20, nullable: true)]
    private ?string $lightTransportKind;

    /**
     * @var array<string, mixed>
     */
    #[ORM\Column(name: 'pickup_address', type: Types::JSONB)]
    private array $pickupAddress;

    /**
     * @var array<string, mixed>
     */
    #[ORM\Column(name: 'dropoff_address', type: Types::JSONB)]
    private array $dropoffAddress;

    /**
     * @var array<string, mixed>
     */
    #[ORM\Column(type: Types::JSONB)]
    private array $parcel;

    #[ORM\Column(name: 'price_amount', type: Types::BIGINT)]
    private int $priceAmount;

    #[ORM\Column(name: 'price_currency', length: 3)]
    private string $priceCurrency;

    /**
     * @var array<string, mixed>
     */
    #[ORM\Column(name: 'price_breakdown', type: Types::JSONB)]
    private array $priceBreakdown;

    #[ORM\Column(name: 'distance_km', type: Types::DECIMAL, precision: 8, scale: 3)]
    private string $distanceKm;

    #[ORM\Column(name: 'eta_minutes')]
    private int $etaMinutes;

    #[ORM\Column(name: 'requested_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $requestedAt;

    #[ORM\Column(name: 'created_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    #[ORM\Column(name: 'cancelled_at', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $cancelledAt = null;

    #[ORM\Version]
    #[ORM\Column(type: Types::INTEGER)]
    private int $version = 1;

    /**
     * @param array<string, mixed> $pickupAddress
     * @param array<string, mixed> $dropoffAddress
     * @param array<string, mixed> $parcel
     * @param array<string, mixed> $priceBreakdown
     */
    public function __construct(
        Uuid $id,
        string $number,
        string $trackingCode,
        UserRecord $sender,
        ZoneRecord $zone,
        string $transportType,
        ?string $lightTransportKind,
        array $pickupAddress,
        array $dropoffAddress,
        array $parcel,
        int $priceAmount,
        string $priceCurrency,
        array $priceBreakdown,
        string $distanceKm,
        int $etaMinutes,
        \DateTimeImmutable $requestedAt,
        OrderStatus $status = OrderStatus::Created,
    ) {
        $this->id = $id;
        $this->number = $number;
        $this->trackingCode = $trackingCode;
        $this->sender = $sender;
        $this->zone = $zone;
        $this->status = $status->value;
        $this->transportType = $transportType;
        $this->lightTransportKind = $lightTransportKind;
        $this->pickupAddress = $pickupAddress;
        $this->dropoffAddress = $dropoffAddress;
        $this->parcel = $parcel;
        $this->priceAmount = $priceAmount;
        $this->priceCurrency = $priceCurrency;
        $this->priceBreakdown = $priceBreakdown;
        $this->distanceKm = $distanceKm;
        $this->etaMinutes = $etaMinutes;
        $this->requestedAt = $requestedAt;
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

    public function number(): string
    {
        return $this->number;
    }

    public function trackingCode(): string
    {
        return $this->trackingCode;
    }

    public function sender(): UserRecord
    {
        return $this->sender;
    }

    public function zone(): ZoneRecord
    {
        return $this->zone;
    }

    public function status(): OrderStatus
    {
        return OrderStatus::from($this->status);
    }

    /**
     * Текущее место в Workflow: единственная точка чтения статуса функцией.
     */
    public function getOrderStatus(): OrderStatus
    {
        return $this->status();
    }

    /**
     * Отметка нового статуса. Вызывается только слоем Workflow после проверки
     * допустимости перехода и прав: прямых присваиваний статуса в коде нет.
     *
     * @param array<string, mixed> $context
     */
    public function setOrderStatus(OrderStatus $status, array $context = []): void
    {
        if ($this->status() === $status) {
            return;
        }

        $this->status = $status->value;
    }

    public function markCancelled(\DateTimeImmutable $at): void
    {
        $this->cancelledAt = $at;
    }

    public function transportType(): string
    {
        return $this->transportType;
    }

    public function lightTransportKind(): ?string
    {
        return $this->lightTransportKind;
    }

    /**
     * @return array<string, mixed>
     */
    public function pickupAddress(): array
    {
        return $this->pickupAddress;
    }

    /**
     * @return array<string, mixed>
     */
    public function dropoffAddress(): array
    {
        return $this->dropoffAddress;
    }

    /**
     * @return array<string, mixed>
     */
    public function parcel(): array
    {
        return $this->parcel;
    }

    public function priceAmount(): int
    {
        return $this->priceAmount;
    }

    public function priceCurrency(): string
    {
        return $this->priceCurrency;
    }

    /**
     * @return array<string, mixed>
     */
    public function priceBreakdown(): array
    {
        return $this->priceBreakdown;
    }

    public function distanceKm(): string
    {
        return $this->distanceKm;
    }

    public function etaMinutes(): int
    {
        return $this->etaMinutes;
    }

    public function requestedAt(): \DateTimeImmutable
    {
        return $this->requestedAt;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function cancelledAt(): ?\DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    public function version(): int
    {
        return $this->version;
    }
}
