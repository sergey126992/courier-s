<?php

declare(strict_types=1);

namespace App\Infrastructure\Security\Jwt;

use App\Application\Identity\Port\TokenRevoker;
use Lexik\Bundle\JWTAuthenticationBundle\Services\BlockedTokenManagerInterface;

/**
 * Отзыв токена: jti попадает в список заблокированных до истечения exp.
 *
 * Хранилище — пул cache.jwt_blocklist (Redis в dev/prod, см. cache.yaml).
 */
final readonly class BlocklistTokenRevoker implements TokenRevoker
{
    public function __construct(
        private BlockedTokenManagerInterface $blockedTokens,
    ) {
    }

    public function revoke(string $jti, int $expiresAt): void
    {
        $this->blockedTokens->add(['jti' => $jti, 'exp' => $expiresAt]);
    }
}
