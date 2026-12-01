<?php

declare(strict_types=1);

namespace App\Application\Health;

/**
 * Порт проверки состояния сервиса.
 *
 * Реализация живёт в Infrastructure и знает про БД, Redis и журнал событий;
 * Presentation получает только этот интерфейс.
 */
interface HealthCheck
{
    public function check(): HealthReport;
}
