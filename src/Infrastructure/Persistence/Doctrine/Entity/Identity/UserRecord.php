<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Entity\Identity;

use App\Domain\Identity\Role;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Запись пользователя в базе.
 *
 * Это сущность хранения, а не доменный объект: она знает про Doctrine и
 * про интерфейсы безопасности Symfony. Домен получает данные через
 * Application-порт и read-модель.
 */
#[ORM\Entity]
#[ORM\Table(name: 'users')]
#[ORM\UniqueConstraint(name: 'uniq_users_email', columns: ['email'])]
#[ORM\UniqueConstraint(name: 'uniq_users_notifier_id', columns: ['notifier_id'])]
#[ORM\HasLifecycleCallbacks]
class UserRecord implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    /**
     * Числовой псевдоидентификатор для сервиса оповещений (контракты v1).
     *
     * Значение выдаёт последовательность при вставке строки: колонка не пишется
     * из PHP (insertable/updatable false) и заполняется базой, поэтому геттера
     * для сценариев нет — идентификатор читает порт уведомлений из базы.
     *
     * Колонку заполняет база (DEFAULT nextval), PHP её только читает.
     */
    #[ORM\Column(
        name: 'notifier_id',
        type: Types::BIGINT,
        insertable: false,
        updatable: false,
        options: ['default' => "nextval('user_notifier_seq'::regclass)"],
    )]
    // @phpstan-ignore property.onlyRead (значение выдаёт DEFAULT nextval в базе)
    private int $notifierId;

    #[ORM\Column(length: 180)]
    private string $email;

    #[ORM\Column(name: 'password', length: 255)]
    private string $passwordHash;

    #[ORM\Column(length: 120)]
    private string $name;

    #[ORM\Column(type: Types::STRING, length: 20, enumType: Role::class)]
    private Role $role;

    #[ORM\Column(name: 'email_verified_at', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $emailVerifiedAt = null;

    /**
     * Версия токенов: увеличивается, когда нужно отозвать все выданные токены.
     */
    #[ORM\Column(name: 'token_version', options: ['default' => 0])]
    private int $tokenVersion = 0;

    #[ORM\Column(name: 'created_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    #[ORM\OneToOne(mappedBy: 'user', targetEntity: SenderProfileRecord::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    private ?SenderProfileRecord $senderProfile = null;

    public function __construct(
        Uuid $id,
        string $email,
        string $passwordHash,
        string $name,
        Role $role,
    ) {
        $this->id = $id;
        $this->email = $email;
        $this->passwordHash = $passwordHash;
        $this->name = $name;
        $this->role = $role;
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

    public function email(): string
    {
        return $this->email;
    }

    public function passwordHash(): string
    {
        return $this->passwordHash;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function role(): Role
    {
        return $this->role;
    }

    /**
     * Числовой псевдоидентификатор для сервиса оповещений.
     *
     * Значение выдаёт последовательность базы при вставке строки, поэтому
     * геттер только читает записанное значение; порт уведомлений переводит
     * UUID пользователя в это число.
     */
    public function notifierId(): int
    {
        return $this->notifierId;
    }

    public function emailVerifiedAt(): ?\DateTimeImmutable
    {
        return $this->emailVerifiedAt;
    }

    public function tokenVersion(): int
    {
        return $this->tokenVersion;
    }

    public function senderProfile(): ?SenderProfileRecord
    {
        return $this->senderProfile;
    }

    public function rename(string $name): void
    {
        $this->name = $name;
    }

    public function markEmailVerified(\DateTimeImmutable $at): void
    {
        $this->emailVerifiedAt ??= $at;
    }

    /**
     * Меняет пароль и поднимает версию токенов: старые токены становятся недействительными.
     */
    public function changePassword(string $passwordHash): void
    {
        $this->passwordHash = $passwordHash;
        ++$this->tokenVersion;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function bumpTokenVersion(): void
    {
        ++$this->tokenVersion;
    }

    public function setSenderProfile(SenderProfileRecord $profile): void
    {
        $this->senderProfile = $profile;
    }

    public function getUserIdentifier(): string
    {
        // Идентификатор — технический id: email в токен не попадает.
        return $this->id->toRfc4122();
    }

    /**
     * @return list<string>
     */
    public function getRoles(): array
    {
        return [$this->role->securityRole(), 'ROLE_USER'];
    }

    public function getPassword(): ?string
    {
        return $this->passwordHash;
    }

    public function eraseCredentials(): void
    {
        // Открытых данных на объекте нет.
    }
}
