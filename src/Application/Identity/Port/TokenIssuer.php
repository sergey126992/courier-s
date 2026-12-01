<?php

declare(strict_types=1);

namespace App\Application\Identity\Port;

use App\Application\Identity\UserAccount;

/**
 * Выдача токена доступа. Реализация — JWT в Infrastructure.
 */
interface TokenIssuer
{
    public function issue(UserAccount $account): string;
}
