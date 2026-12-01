<?php

declare(strict_types=1);

namespace App\Infrastructure\Outbox;

use App\Application\Outbox\Port\EventNameResolver;
use App\Application\Outbox\Port\OutboxStore;
use App\Domain\Shared\DomainEventDispatcher;
use App\Infrastructure\Http\RequestId\RequestIdContext;
use Symfony\Component\Uid\Uuid;

/**
 * Публикация доменного события через журнал (FR-NTF-201).
 *
 * Событие пишется строкой в `outbox_messages` в той же транзакции, что и
 * бизнес-изменение: если транзакция откатится, события тоже не будет.
 * `correlation_id` берётся из контекста запроса, чтобы журнал связывался с логами.
 */
final readonly class OutboxDomainEventDispatcher implements DomainEventDispatcher
{
    public function __construct(
        private OutboxStore $store,
        private EventNameResolver $names,
        private RequestIdContext $requestId,
    ) {
    }

    public function dispatch(object $event): void
    {
        $this->store->enqueue($event, $this->names->resolve($event), Uuid::v7()->toRfc4122(), $this->requestId->get());
    }
}
