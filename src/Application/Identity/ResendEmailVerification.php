<?php

declare(strict_types=1);

namespace App\Application\Identity;

use App\Application\Identity\Port\EmailVerificationSender;
use App\Application\Identity\Port\UserAccountRepository;
use App\Domain\Identity\Exception\UserNotFound;

/**
 * Повторная отправка письма с подтверждением.
 */
final readonly class ResendEmailVerification
{
    public function __construct(
        private UserAccountRepository $users,
        private EmailVerificationSender $verificationSender,
    ) {
    }

    public function __invoke(string $userId): void
    {
        $account = $this->users->findById($userId);

        if (null === $account) {
            throw UserNotFound::withId($userId);
        }

        if ($account->isEmailVerified()) {
            return;
        }

        $this->verificationSender->send($account->id, $account->email, $account->name);
    }
}
