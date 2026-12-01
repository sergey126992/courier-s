<?php

declare(strict_types=1);

namespace App\Application\Tracking\Port;

use App\Application\Tracking\TrackingPointPage;

/**
 * Порт чтения ленты геоточек по заказу (FR-TRK-127).
 *
 * Курсор — пара `(recorded_at, id)`: страницы не пересекаются и не теряют
 * строк, даже если лента продолжает расти.
 */
interface TrackingPointReader
{
    public function pageForOrder(string $orderId, ?string $cursor, int $limit): TrackingPointPage;
}
