<?php

declare(strict_types=1);

namespace App\Infrastructure\Security\Jwt;

use App\Application\Identity\Port\TokenIssuer;
use App\Application\Identity\UserAccount;
use App\Infrastructure\Security\Identity\UserProvider;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;

/**
 * Выдаёт JWT для пользователя.
 */
final readonly class JwtTokenIssuer implements TokenIssuer
{
    public function __construct(
        private JWTTokenManagerInterface $jwtManager,
        private UserProvider $userProvider,
    ) {
    }

    public function issue(UserAccount $account): string
    {
        return $this->jwtManager->create($this->userProvider->loadUserByIdentifier($account->id));
    }
}
