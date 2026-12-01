<?php

declare(strict_types=1);

namespace App\Infrastructure\Health\Probe;

use App\Application\Health\HealthCheckResult;

/**
 * Проверка одной зависимости. Реализации помечены тегом app.health_probe
 * и собираются в SystemHealthCheck.
 */
interface HealthProbe
{
    public function check(): HealthCheckResult;
}
