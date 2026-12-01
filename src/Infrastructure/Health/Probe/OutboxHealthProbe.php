<?php

declare(strict_types=1);

namespace App\Infrastructure\Health\Probe;

use App\Application\Health\HealthCheckResult;
use App\Application\Health\HealthStatus;
use App\Application\Outbox\Port\OutboxStore;
use App\Application\Shared\Port\Clock;

/**
 * Отставание журнала исходящих событий (пункт 27 плана).
 *
 * Порог `degraded` и `fail` задаётся конфигурацией. Показывается лаг самого
 * старого неопубликованного события и число необработанных/отклонённых строк:
 * публикация идёт сама по расписанию, поэтому рост лага — сигнал, а не норма.
 */
final readonly class OutboxHealthProbe implements HealthProbe
{
    public function __construct(
        private OutboxStore $store,
        private Clock $clock,
        private int $degradedLagSeconds,
        private int $failLagSeconds,
    ) {
    }

    public function check(): HealthCheckResult
    {
        try {
            // Наличие таблицы проверяется прямым запросом: журнал исключён из
            // сравнения схемы, поэтому интроспекция его не видит.
            $statistics = $this->store->statistics($this->clock->now());
        } catch (\Throwable) {
            return new HealthCheckResult('outbox', HealthStatus::NoData, 'Журнал исходящих событий ещё не создан.');
        }

        $details = \sprintf(
            'lag=%ds pending=%d failed=%d',
            $statistics['lag_seconds'],
            $statistics['pending'],
            $statistics['failed'],
        );

        $status = match (true) {
            $statistics['lag_seconds'] >= $this->failLagSeconds => HealthStatus::Fail,
            $statistics['lag_seconds'] >= $this->degradedLagSeconds => HealthStatus::Degraded,
            default => HealthStatus::Ok,
        };

        return new HealthCheckResult('outbox', $status, $details);
    }
}
