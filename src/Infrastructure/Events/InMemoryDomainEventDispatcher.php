<?php

declare(strict_types=1);

namespace App\Infrastructure\Events;

use App\Domain\Shared\DomainEventDispatcher;

/**
 * Заглушка публикации доменных событий.
 *
 * События складываются в память процесса: этого достаточно, чтобы сценарии
 * и тесты видели факт события. Настоящая доставка через журнал Outbox
 * появится в пункте 26 — тогда эта реализация будет заменена.
 */
final class InMemoryDomainEventDispatcher implements DomainEventDispatcher
{
    /**
     * @var list<object>
     */
    private array $events = [];

    public function dispatch(object $event): void
    {
        $this->events[] = $event;
    }

    /**
     * События, отправленные с момента старта процесса.
     *
     * @return list<object>
     */
    public function dispatched(): array
    {
        return $this->events;
    }

    public function clear(): void
    {
        $this->events = [];
    }
}
