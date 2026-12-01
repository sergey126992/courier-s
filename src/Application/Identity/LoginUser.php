<?php

declare(strict_types=1);

namespace App\Application\Identity;

use App\Application\Identity\Port\PasswordVerifier;
use App\Application\Identity\Port\TokenIssuer;
use App\Application\Identity\Port\UserAccountRepository;
use App\Domain\Identity\Exception\EmailNotVerified;
use App\Domain\Identity\Exception\InvalidCredentials;

/**
 * Вход по email и паролю. Возвращает токен доступа.
 */
final readonly class LoginUser
{
    public function __construct(
        private UserAccountRepository $users,
        private PasswordVerifier $passwords,
        private TokenIssuer $tokenIssuer,
    ) {
    }

    public function __invoke(string $email, string $password): string
    {
        $account = $this->users->findByEmail(mb_strtolower(trim($email)));

        // Одна и та же ошибка для «нет пользователя» и «неверный пароль».
        if (null === $account || !$this->passwords->verify($password, $account->passwordHash)) {
            throw InvalidCredentials::create();
        }

        if (!$account->isEmailVerified()) {
            throw EmailNotVerified::create();
        }

        return $this->tokenIssuer->issue($account);
    }
}
