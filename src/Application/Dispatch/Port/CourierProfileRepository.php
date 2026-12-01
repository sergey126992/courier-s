<?php

declare(strict_types=1);

namespace App\Application\Dispatch\Port;

use App\Domain\Dispatch\CourierProfile;

/**
 * Порт профилей курьеров.
 */
interface CourierProfileRepository
{
    public function findByUser(string $courierId): ?CourierProfile;
}
