<?php

declare(strict_types=1);

namespace App\Application\Dispatch\Port;

use App\Application\Dispatch\AssignmentPage;

/**
 * Порт списка назначений курьера (FR-DSP-146).
 *
 * Активное назначение идёт первым, история листается курсором по
 * `(assigned_at, id)`: без OFFSET и без пересечения страниц.
 */
interface AssignmentListReader
{
    public function pageForCourier(string $courierId, ?string $cursor, int $limit): AssignmentPage;
}
