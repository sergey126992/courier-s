<?php

declare(strict_types=1);

namespace App\Application\Shared\Port;

/**
 * Часы приложения.
 *
 * Сценарии не зависят от библиотеки времени: время приходит из порта,
 * поэтому в тестах его можно зафиксировать, а в коде не появляется hidden-зависимость
 * от системных часов.
 */
interface Clock
{
    public function now(): \DateTimeImmutable;
}
