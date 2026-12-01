<?php

declare(strict_types=1);

namespace App\Domain\Tracking;

/**
 * Источник геоточки (FR-TRK-106).
 *
 * На этом этапе единственное значение — курьер; набор расширяемый: схема
 * хранит строку, поэтому новые источники не требуют миграции.
 */
enum TrackingPointSource: string
{
    case Courier = 'courier';
}
