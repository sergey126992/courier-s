<?php

declare(strict_types=1);

namespace App\Infrastructure\Notifications;

use App\Application\Notifications\Port\NotifierIdentifiers;
use App\Domain\Dispatch\Event\CourierAssigned;
use App\Domain\Identity\Event\UserContactChanged;
use App\Domain\Order\Event\OrderCreated;
use App\Domain\Order\Event\OrderDelivered;
use App\Domain\Order\Event\OrderFailed;
use App\Domain\Order\Event\OrderPickedUp;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Сборка конверта и payload события по общему договору (схемы `*.v1.json`, ЧТЗ 8.3).
 *
 * Идентификаторы в контрактах — целые числа: сервис оповещений разбирает `int64`
 * и держит собственные числовые ключи. Поэтому UUID проекта переводятся в
 * псевдоидентификаторы портом {@see NotifierIdentifiers}: `order_id`, `sender_id`,
 * `courier_id`, `assignment_id`, `user_id` и `aggregate_id` — числа.
 * `event_id` остаётся UUID-строкой сообщения журнала, `occurred_at` — ISO-8601,
 * `locale` — локаль приложения из конфигурации.
 *
 * Для событий без контракта payload остаётся «как есть» из публичных свойств: такое
 * событие валидатор пометит `EVENT_CONTRACT_UNKNOWN`, и оно не потеряется в журнале.
 */
final readonly class EventPayloadFactory
{
    public function __construct(
        #[Autowire('%courier.default_locale%')]
        private string $locale,
        private NotifierIdentifiers $notifierIdentifiers,
    ) {
    }

    /**
     * @param array{type: string, version: int, stream: string, aggregate: string} $name
     *
     * @return array{envelope: array<string, mixed>, occurred_at: \DateTimeImmutable}
     */
    public function build(object $event, array $name, string $messageId, ?string $correlationId, \DateTimeImmutable $now): array
    {
        $occurredAt = $this->occurredAt($event) ?? $now;

        return [
            'envelope' => [
                'message_id' => $messageId,
                'event_type' => $name['type'],
                'schema_version' => 'v'.$name['version'],
                'correlation_id' => $correlationId,
                'aggregate_type' => $name['aggregate'],
                'aggregate_id' => $this->aggregateId($event),
                'occurred_at' => $occurredAt->format(\DateTimeInterface::ATOM),
                'stream' => $name['stream'],
                'payload' => $this->payload($event, $messageId, $occurredAt),
            ],
            'occurred_at' => $occurredAt,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(object $event, string $messageId, \DateTimeImmutable $occurredAt): array
    {
        $instant = $occurredAt->format(\DateTimeInterface::ATOM);

        return match (true) {
            $event instanceof OrderCreated => [
                'event_id' => $messageId,
                'order_id' => $this->notifierIdentifiers->forOrder($event->orderId),
                'tracking_code' => $event->trackingCode,
                'sender_id' => $this->notifierIdentifiers->forUser($event->senderId),
                'status' => $event->status->value,
                'occurred_at' => $instant,
                'locale' => $this->locale,
            ],
            $event instanceof CourierAssigned => [
                'event_id' => $messageId,
                'order_id' => $this->notifierIdentifiers->forOrder($event->orderId),
                'tracking_code' => $event->trackingCode,
                'sender_id' => $this->notifierIdentifiers->forUser($event->senderId),
                'status' => 'assigned',
                'occurred_at' => $instant,
                'locale' => $this->locale,
                'courier_id' => $this->notifierIdentifiers->forUser($event->courierId),
                'assignment_id' => $this->notifierIdentifiers->forAssignment($event->assignmentId),
                'assigned_at' => $instant,
            ],
            $event instanceof OrderPickedUp => [
                'event_id' => $messageId,
                'order_id' => $this->notifierIdentifiers->forOrder($event->orderId),
                'tracking_code' => $event->trackingCode,
                'sender_id' => $this->notifierIdentifiers->forUser($event->senderId),
                'status' => 'picked_up',
                'occurred_at' => $instant,
                'locale' => $this->locale,
                'courier_id' => $this->notifierIdentifiers->forUser($event->courierId),
                'assignment_id' => $this->notifierIdentifiers->forAssignment($event->assignmentId),
                'picked_up_at' => $instant,
            ],
            $event instanceof OrderDelivered => [
                'event_id' => $messageId,
                'order_id' => $this->notifierIdentifiers->forOrder($event->orderId),
                'tracking_code' => $event->trackingCode,
                'sender_id' => $this->notifierIdentifiers->forUser($event->senderId),
                'status' => 'delivered',
                'occurred_at' => $instant,
                'locale' => $this->locale,
                'courier_id' => $this->notifierIdentifiers->forUser($event->courierId),
                'assignment_id' => $this->notifierIdentifiers->forAssignment($event->assignmentId),
                'delivered_at' => $instant,
            ],
            $event instanceof OrderFailed => [
                'event_id' => $messageId,
                'order_id' => $this->notifierIdentifiers->forOrder($event->orderId),
                'tracking_code' => $event->trackingCode,
                'sender_id' => $this->notifierIdentifiers->forUser($event->senderId),
                'status' => 'failed',
                'occurred_at' => $instant,
                'locale' => $this->locale,
                'courier_id' => $this->notifierIdentifiers->forUser($event->courierId),
                'assignment_id' => $this->notifierIdentifiers->forAssignment($event->assignmentId),
                'failure_reason' => $event->reason,
                'failed_at' => $instant,
            ],
            $event instanceof UserContactChanged => [
                'event_id' => $messageId,
                'user_id' => $this->notifierIdentifiers->forUser($event->userId),
                'email' => $event->email,
                'locale' => $this->locale,
                'occurred_at' => $instant,
            ],
            default => array_map($this->normalize(...), get_object_vars($event)),
        };
    }

    /**
     * Числовой идентификатор агрегата: у событий без контракта его нет.
     */
    private function aggregateId(object $event): int
    {
        return match (true) {
            $event instanceof OrderCreated,
            $event instanceof CourierAssigned,
            $event instanceof OrderPickedUp,
            $event instanceof OrderDelivered,
            $event instanceof OrderFailed => $this->notifierIdentifiers->forOrder($event->orderId),
            $event instanceof UserContactChanged => $this->notifierIdentifiers->forUser($event->userId),
            default => 0,
        };
    }

    private function occurredAt(object $event): ?\DateTimeImmutable
    {
        $fields = get_object_vars($event);
        $value = $fields['occurredAt'] ?? $fields['assignedAt'] ?? $fields['startedAt'] ?? null;

        return $value instanceof \DateTimeImmutable ? $value : null;
    }

    private function normalize(mixed $value): mixed
    {
        return match (true) {
            $value instanceof \DateTimeImmutable => $value->format(\DateTimeInterface::ATOM),
            $value instanceof \BackedEnum => $value->value,
            default => $value,
        };
    }
}
