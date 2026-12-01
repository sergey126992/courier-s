<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/**
 * Порт публикации доменных событий.
 *
 * Домен и сценарии сообщают «что произошло», не зная, куда событие уйдёт:
 * в память, в очередь, в журнал Outbox. Реализация по умолчанию — заглушка,
 * полноценный Outbox появится в пункте 26.
 */
interface DomainEventDispatcher
{
    public function dispatch(object $event): void;
}
