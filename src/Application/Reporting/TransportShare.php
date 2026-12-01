<?php

declare(strict_types=1);

namespace App\Application\Reporting;

use App\Domain\Identity\TransportType;

/**
 * Строка разреза по виду транспорта (FR-RPT-131…135).
 *
 * Доля и ранг посчитаны оконными функциями в том же запросе, что и итоги:
 * приложение не пересчитывает их по строкам.
 */
final readonly class TransportShare
{
    public function __construct(
        public TransportType $transportType,
        public int $ordersCreated,
        public int $ordersDelivered,
        public int $revenue,
        public float $sharePercent,
        public int $rank,
    ) {
    }
}
