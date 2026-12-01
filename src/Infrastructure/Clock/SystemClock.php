<?php

declare(strict_types=1);

namespace App\Infrastructure\Clock;

use App\Application\Shared\Port\Clock;
use Symfony\Component\Clock\ClockInterface;

/**
 * Системные часы приложения.
 *
 * Оборачивают часы Symfony: сервис можно подменить в тестах и консольных
 * командах, не меняя сценарии.
 */
final readonly class SystemClock implements Clock
{
    public function __construct(
        private ClockInterface $clock,
    ) {
    }

    public function now(): \DateTimeImmutable
    {
        return $this->clock->now();
    }
}
