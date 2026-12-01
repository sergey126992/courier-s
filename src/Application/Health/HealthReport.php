<?php

declare(strict_types=1);

namespace App\Application\Health;

/**
 * Сводный отчёт о состоянии сервиса.
 */
final readonly class HealthReport
{
    /**
     * @param array<string, HealthCheckResult> $checks
     */
    public function __construct(
        public HealthStatus $status,
        public array $checks,
        public \DateTimeImmutable $checkedAt,
    ) {
    }
}
