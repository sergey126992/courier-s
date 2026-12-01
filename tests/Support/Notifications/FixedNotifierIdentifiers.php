<?php

declare(strict_types=1);

namespace App\Tests\Support\Notifications;

use App\Application\Notifications\Port\NotifierIdentifiers;

/**
 * Детерминированные псевдоидентификаторы для контрактных тестов.
 *
 * Каждой сущности один раз выдаётся последовательное число: тест видит, что
 * UUID в контракт не попадает, а значение стабильно между событиями.
 */
final class FixedNotifierIdentifiers implements NotifierIdentifiers
{
    /**
     * @var array<string, int>
     */
    private array $values = [];

    private int $next = 1;

    public function forUser(string $userId): int
    {
        return $this->value('user', $userId);
    }

    public function forOrder(string $orderId): int
    {
        return $this->value('order', $orderId);
    }

    public function forAssignment(string $assignmentId): int
    {
        return $this->value('assignment', $assignmentId);
    }

    public function orderUuid(int $notifierOrderId): ?string
    {
        return \sprintf('0190c3f2-0000-7000-8000-%012d', $notifierOrderId);
    }

    private function value(string $kind, string $id): int
    {
        return $this->values[$kind.':'.$id] ??= $this->next++;
    }
}
