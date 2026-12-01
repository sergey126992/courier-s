<?php

declare(strict_types=1);

namespace App\Application\Identity;

use App\Application\Identity\Port\EmailVerificationSender;
use App\Application\Identity\Port\PasswordVerifier;
use App\Application\Identity\Port\UserAccountRepository;
use App\Application\Shared\Port\Clock;
use App\Domain\Identity\Event\UserContactChanged;
use App\Domain\Identity\Exception\EmailAlreadyRegistered;
use App\Domain\Identity\Role;
use App\Domain\Shared\DomainEventDispatcher;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Регистрация отправителя: создание пользователя и письмо с подтверждением.
 */
final readonly class RegisterSender
{
    public function __construct(
        private UserAccountRepository $users,
        private PasswordVerifier $passwords,
        private EmailVerificationSender $verificationSender,
        private DomainEventDispatcher $events,
        private Clock $clock,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(
        string $email,
        string $password,
        string $name,
        ?string $phone = null,
        ?string $company = null,
    ): string {
        $normalizedEmail = mb_strtolower(trim($email));

        if ($this->users->emailExists($normalizedEmail)) {
            throw EmailAlreadyRegistered::becauseEmailExists($normalizedEmail);
        }

        $passwordHash = $this->passwords->hash($password);

        $account = $this->entityManager->wrapInTransaction(function () use ($normalizedEmail, $passwordHash, $name, $phone, $company): UserAccount {
            $account = $this->users->create($normalizedEmail, $passwordHash, $name, Role::Sender);

            if (null !== $phone || null !== $company) {
                $this->users->updateProfile($account->id, $name, $phone, $company, null);
            }

            // Сервис оповещений узнаёт адрес получателя из этого события:
            // строка журнала пишется в той же транзакции, что и пользователь.
            $this->events->dispatch(new UserContactChanged($account->id, $normalizedEmail, $this->clock->now()));

            return $account;
        });

        $this->verificationSender->send($account->id, $account->email, $account->name);

        return $account->id;
    }
}
