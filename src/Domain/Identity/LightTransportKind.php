<?php

declare(strict_types=1);

namespace App\Domain\Identity;

/**
 * Уточнение для лёгкого транспорта. Для остальных видов не применимо.
 */
enum LightTransportKind: string
{
    case Bicycle = 'bicycle';
    case Scooter = 'scooter';
    case EScooter = 'e_scooter';
    case EBike = 'e_bike';
}
