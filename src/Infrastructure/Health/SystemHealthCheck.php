<?php

declare(strict_types=1);

namespace App\Infrastructure\Health;

use App\Application\Health\HealthCheck;
use App\Application\Health\HealthReport;
use App\Application\Health\HealthStatus;
use App\Infrastructure\Health\Probe\HealthProbe;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Собирает отчёт из всех проверок, помеченных тегом app.health_probe.
 */
final readonly class SystemHealthCheck implements HealthCheck
{
    /**
     * @param iterable<HealthProbe> $probes
     */
    public function __construct(
        #[AutowireIterator('app.health_probe')]
        private iterable $probes,
    ) {
    }

    public function check(): HealthReport
    {
        $checks = [];
        $status = HealthStatus::Ok;

        foreach ($this->probes as $probe) {
            $result = $probe->check();
            $checks[$result->name] = $result;
            $status = self::worst($status, $result->status);
        }

        return new HealthReport($status, $checks, new \DateTimeImmutable());
    }

    private static function worst(HealthStatus $current, HealthStatus $candidate): HealthStatus
    {
        // «Нет данных» не ухудшает общий статус: это не ошибка.
        if (HealthStatus::NoData === $candidate) {
            return $current;
        }

        return self::rank($candidate) > self::rank($current) ? $candidate : $current;
    }

    private static function rank(HealthStatus $status): int
    {
        return match ($status) {
            HealthStatus::Ok => 0,
            HealthStatus::Degraded => 1,
            HealthStatus::Fail => 2,
            HealthStatus::NoData => -1,
        };
    }
}
