<?php

declare(strict_types=1);

namespace App\Tests\Unit\Notifications;

use App\Infrastructure\Notifications\Amqp\NotificationOutcomeMapper;
use App\Infrastructure\Notifications\Amqp\NotificationOutcomeRejected;
use App\Infrastructure\Notifications\Schema\EventSchemaValidator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

/**
 * Обратное событие сервиса оповещений → сообщение обработчика (пункт 36 плана).
 *
 * Конверт проверяется общей схемой каталога: валидное событие разбирается
 * в поля, неизвестный тип/версия и битое тело отклоняются с техническим кодом.
 */
final class NotificationOutcomeMapperTest extends TestCase
{
    private const string SCHEMA_DIRECTORY = __DIR__.'/../../../contracts/notifications';

    #[Test]
    public function itMapsSentNotification(): void
    {
        $outcome = $this->mapper()->map($this->json($this->envelope('notification.sent', [
            'status' => 'sent',
        ])));

        self::assertSame('0190c3f2-9a1e-7c4b-8f0d-2b6a5c7d8e9f', $outcome->messageId);
        self::assertSame('sent', $outcome->status);
        self::assertSame('777', $outcome->notificationId);
        self::assertSame(42, $outcome->orderNotifierId);
        self::assertSame(7, $outcome->recipientId);
        self::assertSame('email', $outcome->channel);
        self::assertSame(1, $outcome->attempt);
        self::assertNull($outcome->errorCode);
        self::assertNotNull($outcome->occurredAt);
    }

    #[Test]
    public function itMapsFailedNotificationWithErrorCode(): void
    {
        $outcome = $this->mapper()->map($this->json($this->envelope('notification.failed', [
            'status' => 'failed',
            'error_code' => 'SMTP_TIMEOUT',
            'attempt' => 3,
        ])));

        self::assertSame('failed', $outcome->status);
        self::assertSame('SMTP_TIMEOUT', $outcome->errorCode);
        self::assertSame(3, $outcome->attempt);
    }

    #[Test]
    public function itRejectsUnknownEventType(): void
    {
        $this->expectException(NotificationOutcomeRejected::class);
        $this->expectExceptionMessage(EventSchemaValidator::UNKNOWN);

        $body = $this->json($this->envelope('notification.sent', [], 'notification.cancelled'));

        $this->mapper()->map($body);
    }

    #[Test]
    public function itRejectsEnvelopeThatViolatesSchema(): void
    {
        $envelope = $this->envelope('notification.sent', ['status' => 'sent']);
        /* @var array{payload: array<string, mixed>} $envelope */
        unset($envelope['payload']['recipient_id']);

        $this->expectException(NotificationOutcomeRejected::class);
        $this->expectExceptionMessage(EventSchemaValidator::INVALID);

        $this->mapper()->map($this->json($envelope));
    }

    #[Test]
    public function itRejectsBrokenBody(): void
    {
        $this->expectException(NotificationOutcomeRejected::class);
        $this->expectExceptionMessage(NotificationOutcomeMapper::BODY_INVALID);

        $this->mapper()->map('{"message_id":');
    }

    /**
     * @param array<string, mixed> $payloadOverrides
     *
     * @return array<string, mixed>
     */
    private function envelope(string $eventType, array $payloadOverrides = [], ?string $declaredType = null): array
    {
        $occurredAt = '2026-11-23T18:00:00+03:00';

        return [
            'message_id' => '0190c3f2-9a1e-7c4b-8f0d-2b6a5c7d8e9f',
            'event_type' => $declaredType ?? $eventType,
            'schema_version' => 'v1',
            'correlation_id' => '01a20989-8e35-7927-906d-8e44fa75ba23',
            'aggregate_type' => 'notification',
            'aggregate_id' => 777,
            'occurred_at' => $occurredAt,
            'payload' => array_replace([
                'event_id' => Uuid::v7()->toRfc4122(),
                'notification_id' => 777,
                'order_id' => 42,
                'recipient_id' => 7,
                'channel' => 'email',
                'status' => 'sent',
                'attempt' => 1,
                'occurred_at' => $occurredAt,
                'correlation_id' => '01a20989-8e35-7927-906d-8e44fa75ba23',
            ], $payloadOverrides),
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function json(array $data): string
    {
        return json_encode($data, \JSON_THROW_ON_ERROR);
    }

    private function mapper(): NotificationOutcomeMapper
    {
        return new NotificationOutcomeMapper(new EventSchemaValidator(self::SCHEMA_DIRECTORY));
    }
}
