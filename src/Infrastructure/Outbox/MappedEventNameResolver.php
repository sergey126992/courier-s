<?php

declare(strict_types=1);

namespace App\Infrastructure\Outbox;

use App\Application\Outbox\Port\EventNameResolver;

/**
 * Карта «класс события → тип контракта».
 *
 * Версия контракта 1: общие схемы `*.v1.json` описывают идентификаторы целыми числами
 * (ADR-0012 — числовые псевдоидентификаторы `notifier_id`). Неизвестный класс получает
 * производное имя без контракта: событие остаётся в журнале, а публикатор помечает его
 * `EVENT_CONTRACT_UNKNOWN`.
 */
final readonly class MappedEventNameResolver implements EventNameResolver
{
    /**
     * @var array<class-string, array{type: string, version: int, stream: string, aggregate: string}>
     */
    private const array MAP = [
        \App\Domain\Order\Event\OrderCreated::class => ['type' => 'order.created', 'version' => 1, 'stream' => 'events.orders', 'aggregate' => 'order'],
        \App\Domain\Dispatch\Event\CourierAssigned::class => ['type' => 'order.assigned', 'version' => 1, 'stream' => 'events.orders', 'aggregate' => 'order'],
        \App\Domain\Order\Event\OrderPickedUp::class => ['type' => 'order.picked_up', 'version' => 1, 'stream' => 'events.orders', 'aggregate' => 'order'],
        \App\Domain\Order\Event\OrderDelivered::class => ['type' => 'order.delivered', 'version' => 1, 'stream' => 'events.orders', 'aggregate' => 'order'],
        \App\Domain\Order\Event\OrderFailed::class => ['type' => 'order.failed', 'version' => 1, 'stream' => 'events.orders', 'aggregate' => 'order'],
        \App\Domain\Identity\Event\UserContactChanged::class => ['type' => 'user.contact_changed', 'version' => 1, 'stream' => 'events.contacts', 'aggregate' => 'user'],
    ];

    public function resolve(object $event): array
    {
        $class = $event::class;

        if (isset(self::MAP[$class])) {
            return self::MAP[$class];
        }

        $short = substr($class, (int) strrpos($class, '\\') + 1);
        $snake = strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $short));

        return ['type' => 'unknown.'.$snake, 'version' => 1, 'stream' => 'events.unknown', 'aggregate' => 'unknown'];
    }
}
