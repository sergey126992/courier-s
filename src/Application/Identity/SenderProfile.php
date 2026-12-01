<?php

declare(strict_types=1);

namespace App\Application\Identity;

use App\Domain\Security\Subject\ProfileSubject;

/**
 * Профиль отправителя, как его видят сценарии и HTTP-слой.
 *
 * Реализует доменный интерфейс-субъект: Voter проверяет права по профилю,
 * не зная ни про Doctrine, ни про формат ответа API.
 */
final readonly class SenderProfile implements ProfileSubject
{
    /**
     * @param array<string, mixed>|null $defaultAddress
     */
    public function __construct(
        public string $id,
        public string $email,
        public string $name,
        public string $role,
        public bool $emailVerified,
        public ?string $phone,
        public ?string $company,
        public ?array $defaultAddress,
    ) {
    }

    public function ownerId(): string
    {
        return $this->id;
    }

    public function emailVerified(): bool
    {
        return $this->emailVerified;
    }
}
