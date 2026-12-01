<?php

declare(strict_types=1);

namespace App\Infrastructure\Health\Probe;

use App\Application\Health\HealthCheckResult;
use App\Application\Health\HealthStatus;
use Doctrine\DBAL\Connection;

/**
 * Проверка соединения с PostgreSQL: один дешёвый запрос без данных.
 */
final readonly class DatabaseHealthProbe implements HealthProbe
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function check(): HealthCheckResult
    {
        try {
            $this->connection->executeQuery('SELECT 1')->fetchOne();
        } catch (\Throwable) {
            return new HealthCheckResult('database', HealthStatus::Fail, 'Не удалось подключиться к базе данных.');
        }

        return new HealthCheckResult('database', HealthStatus::Ok);
    }
}
