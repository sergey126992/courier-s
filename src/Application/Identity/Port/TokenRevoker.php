<?php

declare(strict_types=1);

namespace App\Application\Identity\Port;

/**
 * Отзыв конкретного токена до истечения срока (список отозванных jti).
 */
interface TokenRevoker
{
    public function revoke(string $jti, int $expiresAt): void;
}
