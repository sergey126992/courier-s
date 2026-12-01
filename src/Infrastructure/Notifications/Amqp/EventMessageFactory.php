<?php

declare(strict_types=1);

namespace App\Infrastructure\Notifications\Amqp;

use PhpAmqpLib\Message\AMQPMessage;
use PhpAmqpLib\Wire\AMQPTable;

/**
 * Сообщение брокера из конверта события (договор с сервисом оповещений).
 *
 * Свойства повторяют публикатор сервиса: `content_type` — JSON, `delivery_mode` —
 * постоянная доставка, `message_id` — идентификатор события, `type` — тип события,
 * `correlation_id` — цепочка запроса, `timestamp` — момент события.
 * Версия схемы уходит заголовком и не влияет на маршрутизацию.
 */
final readonly class EventMessageFactory
{
    private const string CONTENT_TYPE = 'application/json';

    /**
     * @param array<string, mixed> $envelope
     *
     * @throws \InvalidArgumentException если в конверте нет типа события или идентификатора
     */
    public function create(array $envelope): AMQPMessage
    {
        $eventType = $envelope['event_type'] ?? null;
        $messageId = $envelope['message_id'] ?? null;

        if (!\is_string($eventType) || '' === $eventType) {
            throw new \InvalidArgumentException('Конверт события не содержит event_type.');
        }

        if (!\is_string($messageId) || '' === $messageId) {
            throw new \InvalidArgumentException('Конверт события не содержит message_id.');
        }

        $properties = [
            'content_type' => self::CONTENT_TYPE,
            'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
            'message_id' => $messageId,
            'type' => $eventType,
            'timestamp' => $this->timestamp($envelope),
            'application_headers' => $this->headers($envelope),
        ];

        $correlationId = $envelope['correlation_id'] ?? null;

        if (\is_string($correlationId) && '' !== $correlationId) {
            $properties['correlation_id'] = $correlationId;
        }

        return new AMQPMessage($this->body($envelope), $properties);
    }

    /**
     * @param array<string, mixed> $envelope
     */
    private function body(array $envelope): string
    {
        return json_encode($envelope, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param array<string, mixed> $envelope
     */
    private function headers(array $envelope): AMQPTable
    {
        $version = $envelope['schema_version'] ?? '';

        return new AMQPTable(['schema_version' => \is_string($version) ? $version : '']);
    }

    /**
     * @param array<string, mixed> $envelope
     */
    private function timestamp(array $envelope): int
    {
        $occurredAt = $envelope['occurred_at'] ?? null;

        if (\is_string($occurredAt) && '' !== $occurredAt) {
            try {
                return (new \DateTimeImmutable($occurredAt))->getTimestamp();
            } catch (\Exception) {
                // Некорректная дата в конверте не повод терять событие:
                // брокеру уходит момент публикации.
            }
        }

        return time();
    }
}
