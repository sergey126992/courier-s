<?php

declare(strict_types=1);

namespace App\Application\Health;

/**
 * Состояние отдельной зависимости.
 */
enum HealthStatus: string
{
    case Ok = 'ok';
    case Degraded = 'degraded';
    case Fail = 'fail';
    case NoData = 'no_data';
}
