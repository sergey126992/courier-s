<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Entity\Identity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Профиль отправителя: дополняет пользователя контактными данными.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sender_profiles')]
#[ORM\UniqueConstraint(name: 'uniq_sender_profiles_user', columns: ['user_id'])]
#[ORM\HasLifecycleCallbacks]
class SenderProfileRecord
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\OneToOne(inversedBy: 'senderProfile', targetEntity: UserRecord::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private UserRecord $user;

    #[ORM\Column(length: 32, nullable: true)]
    private ?string $phone = null;

    #[ORM\Column(length: 160, nullable: true)]
    private ?string $company = null;

    /**
     * Адрес по умолчанию в виде JSON: структура появится на этапе географии.
     *
     * @var array<string, mixed>|null
     */
    #[ORM\Column(name: 'default_address', type: Types::JSON, nullable: true)]
    private ?array $defaultAddress = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    public function __construct(Uuid $id, UserRecord $user)
    {
        $this->id = $id;
        $this->user = $user;
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
    }

    #[ORM\PreUpdate]
    public function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function user(): UserRecord
    {
        return $this->user;
    }

    public function phone(): ?string
    {
        return $this->phone;
    }

    public function company(): ?string
    {
        return $this->company;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function defaultAddress(): ?array
    {
        return $this->defaultAddress;
    }

    /**
     * Меняет только переданные поля: null означает «не трогать».
     *
     * @param array<string, mixed>|null $defaultAddress
     */
    public function patch(?string $phone, ?string $company, ?array $defaultAddress): void
    {
        if (null !== $phone) {
            $this->phone = $phone;
        }

        if (null !== $company) {
            $this->company = $company;
        }

        if (null !== $defaultAddress) {
            $this->defaultAddress = $defaultAddress;
        }
    }
}
