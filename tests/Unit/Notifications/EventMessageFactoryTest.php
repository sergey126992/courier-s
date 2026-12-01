<?php

declare(strict_types=1);

namespace App\Tests\Unit\Notifications;

use App\Infrastructure\Notifications\Amqp\EventMessageFactory;
use PhpAmqpLib\Message\AMQPMessage;
use PhpAmqpLib\Wire\AMQPTable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Свойства сообщения брокера (пункт 36 плана).
 *
 * Свойства повторяют публикатор сервиса оповещений: тип содержимого, постоянная
 * доставка, идентификатор события, тип события и цепочка корреляции.
 */
final class EventMessageFactoryTest extends TestCase
{
    private const string MESSAGE_ID = '0190c3f2-9a1e-7c4b-8f0d-2b6a5c7d8e9f';

    #[Test]
    public function itBuildsPersistentJsonMessageWithEventProperties(): void
    {
        $envelope = [
            'message_id' => self::MESSAGE_ID,
            'event_type' => 'order.created',
            'schema_version' => 'v1',
            'correlation_id' => 'req-0123456789abcdef',
            'aggregate_type' => 'order',
            'aggregate_id' => '0190c3f2-1111-7c4b-8f0d-2b6a5c7d8e9f',
            'occurred_at' => '2026-11-23T10:00:00+00:00',
            'stream' => 'events.orders',
            'payload' => ['event_id' => self::MESSAGE_ID],
        ];

        $message = (new EventMessageFactory())->create($envelope);
        $properties = $message->get_properties();

        self::assertSame('application/json', $properties['content_type']);
        self::assertSame(AMQPMessage::DELIVERY_MODE_PERSISTENT, $properties['delivery_mode']);
        self::assertSame(self::MESSAGE_ID, $properties['message_id']);
        self::assertSame('order.created', $properties['type']);
        self::assertSame('req-0123456789abcdef', $properties['correlation_id']);
        self::assertSame(strtotime('2026-11-23T10:00:00+00:00'), $properties['timestamp']);

        $headers = $properties['application_headers'];
        self::assertInstanceOf(AMQPTable::class, $headers);
        self::assertSame('v1', $headers->getNativeData()['schema_version']);

        /** @var array<string, mixed> $body */
        $body = json_decode($message->getBody(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame($envelope, $body);
    }

    #[Test]
    public function itOmitsCorrelationIdWhenEnvelopeHasNone(): void
    {
        $message = (new EventMessageFactory())->create([
            'message_id' => self::MESSAGE_ID,
            'event_type' => 'user.contact_changed',
            'occurred_at' => '2026-11-23T10:00:00+00:00',
        ]);

        self::assertArrayNotHasKey('correlation_id', $message->get_properties());
    }

    #[Test]
    public function itRequiresMessageId(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('message_id');

        (new EventMessageFactory())->create(['event_type' => 'order.created']);
    }

    #[Test]
    public function itRequiresEventType(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('event_type');

        (new EventMessageFactory())->create(['message_id' => self::MESSAGE_ID]);
    }
}
