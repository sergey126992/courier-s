<?php

declare(strict_types=1);

namespace App\Tests\Support\Security;

use App\Domain\Security\Subject\ProfileSubject;

/**
 * Профиль-заглушка: владелец и признак подтверждения email.
 */
final readonly class ProfileStub implements ProfileSubject
{
    public function __construct(
        private string $ownerId,
        private bool $emailVerified = true,
    ) {
    }

    public function ownerId(): string
    {
        return $this->ownerId;
    }

    public function emailVerified(): bool
    {
        return $this->emailVerified;
    }
}
