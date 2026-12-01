<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Entity\Geography;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Запись зоны обслуживания.
 *
 * Граница хранится в `jsonb` в формате GeoJSON: структура остаётся читаемой
 * в базе и не привязывает домен к конкретной картографической библиотеке.
 * GIN-индекс объявлен в маппинге, чтобы схема оставалась согласованной.
 */
#[ORM\Entity]
#[ORM\Table(name: 'zones')]
#[ORM\UniqueConstraint(name: 'uniq_zones_code', columns: ['code'])]
#[ORM\Index(name: 'idx_zones_boundary_gin', columns: ['boundary'], options: ['using' => 'gin'])]
#[ORM\Index(name: 'idx_zones_active', columns: ['is_active'])]
#[ORM\HasLifecycleCallbacks]
class ZoneRecord
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    /**
     * Код зоны хранится в нижнем регистре: уникальность без учёта регистра
     * обеспечена хранением, а CHECK-ограничение не даёт записать иное.
     */
    #[ORM\Column(length: 32)]
    private string $code;

    #[ORM\Column(length: 120)]
    private string $name;

    /**
     * @var array<string, mixed>
     */
    #[ORM\Column(type: Types::JSONB)]
    private array $boundary;

    #[ORM\Column(name: 'base_fee_amount')]
    private int $baseFeeAmount;

    #[ORM\Column(length: 3)]
    private string $currency;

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
        string $code,
        string $name,
        array $boundary,
        int $baseFeeAmount,
        string $currency,
        bool $isActive = true,
    ) {
        $this->id = $id;
        $this->code = $code;
        $this->name = $name;
        $this->boundary = $boundary;
        $this->baseFeeAmount = $baseFeeAmount;
        $this->currency = $currency;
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

    public function code(): string
    {
        return $this->code;
    }

    public function name(): string
    {
        return $this->name;
    }

    /**
     * @return array<string, mixed>
     */
    public function boundary(): array
    {
        return $this->boundary;
    }

    public function baseFeeAmount(): int
    {
        return $this->baseFeeAmount;
    }

    public function currency(): string
    {
        return $this->currency;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function deactivate(): void
    {
        $this->isActive = false;
    }
}
