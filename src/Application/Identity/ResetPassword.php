<?php

declare(strict_types=1);

namespace App\Application\Identity;

use App\Application\Identity\Port\PasswordResetRepository;
use App\Application\Identity\Port\PasswordVerifier;
use App\Application\Identity\Port\UserAccountRepository;
use App\Domain\Identity\Exception\InvalidSignature;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Установка нового пароля по одноразовому токену.
 *
 * Успешная смена пароля поднимает версию токенов: все ранее выданные токены
 * доступа перестают действовать, а остальные ссылки восстановления гасятся.
 */
final readonly class ResetPassword
{
    public function __construct(
        private UserAccountRepository $users,
        private PasswordResetRepository $resetTokens,
        private PasswordVerifier $passwords,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(string $token, string $newPassword): void
    {
        $passwordHash = $this->passwords->hash($newPassword);
        $tokenHash = RequestPasswordReset::hashToken($token);

        $this->entityManager->wrapInTransaction(function () use ($tokenHash, $passwordHash): void {
            $userId = $this->resetTokens->consume($tokenHash, new \DateTimeImmutable());

            if (null === $userId) {
                // Неизвестный, уже использованный или просроченный токен.
                throw InvalidSignature::create();
            }

            $this->users->changePassword($userId, $passwordHash);
            $this->resetTokens->invalidateForUser($userId);
        });
    }
}
