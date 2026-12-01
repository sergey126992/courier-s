<?php

declare(strict_types=1);

namespace App\Application\Health;

/**
 * Результат проверки одной зависимости.
 *
 * Поле detail содержит только безопасный текст: ни DSN, ни паролей.
 */
final readonly class HealthCheckResult
{
    public function __construct(
        public string $name,
        public HealthStatus $status,
        public ?string $detail = null,
    ) {
    }
}
