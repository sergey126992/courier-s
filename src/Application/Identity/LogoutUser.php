<?php

declare(strict_types=1);

namespace App\Application\Identity;

use App\Application\Identity\Port\TokenRevoker;

/**
 * Выход: отзывает текущий токен до истечения срока.
 */
final readonly class LogoutUser
{
    public function __construct(
        private TokenRevoker $tokenRevoker,
    ) {
    }

    public function __invoke(string $jti, int $expiresAt): void
    {
        $this->tokenRevoker->revoke($jti, $expiresAt);
    }
}
