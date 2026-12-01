<?php

declare(strict_types=1);

namespace App\Application\Identity;

use App\Application\Identity\Port\PasswordResetRepository;
use App\Application\Identity\Port\PasswordResetSender;
use App\Application\Identity\Port\UserAccountRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Запрос восстановления пароля.
 *
 * Ответ не зависит от того, есть ли такой пользователь: письмо уходит только
 * существующему адресу, и наружу это никак не проявляется.
 */
final readonly class RequestPasswordReset
{
    public function __construct(
        private UserAccountRepository $users,
        private PasswordResetRepository $resetTokens,
        private PasswordResetSender $sender,
        private EntityManagerInterface $entityManager,
        private int $tokenTtlSeconds,
    ) {
    }

    public function __invoke(string $email): void
    {
        $account = $this->users->findByEmail($email);

        if (null === $account) {
            return;
        }

        $token = bin2hex(random_bytes(32));
        $expiresAt = (new \DateTimeImmutable())->modify(\sprintf('+%d seconds', $this->tokenTtlSeconds));

        $this->entityManager->wrapInTransaction(function () use ($account, $token, $expiresAt): void {
            $this->resetTokens->replaceForUser($account->id, self::hashToken($token), $expiresAt);
        });

        $this->sender->send($account->id, $account->email, $account->name, $token);
    }

    /**
     * В базе лежит только хеш: по украденной таблице ссылку не восстановить.
     */
    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }
}
