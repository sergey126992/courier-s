<?php

declare(strict_types=1);

namespace App\Tests\Unit\Notifications;

use App\Application\Notifications\ReadModel\NotificationJournalQuery;
use App\Application\Notifications\ReadModel\NotificationServiceStatus;
use App\Domain\Notifications\Exception\NotificationServiceRejected;
use App\Domain\Notifications\Exception\NotificationServiceUnavailable;
use App\Infrastructure\Notifications\NotificationJournalProxy;
use App\Infrastructure\Notifications\NotifierApiClient;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Журнал уведомлений через MockHttpClient (пункт 37 плана).
 *
 * Проверяет контракт служебного API: фильтры и курсор страницы, повтор строки,
 * коды отказа сервиса (`NOTIFICATION_ALREADY_SENT`, `NOT_FOUND`) и состояние
 * `/health`. Сети тест не касается, повторов и ожиданий нет.
 */
final class NotificationJournalProxyTest extends TestCase
{
    /**
     * @var list<array{method: string, url: string, options: array<string, mixed>}>
     */
    private array $calls = [];

    #[Test]
    public function itReadsJournalPageWithFilters(): void
    {
        $proxy = $this->proxy([
            $this->json([
                'data' => [
                    $this->row(431, 'queued', null),
                    $this->row(430, 'failed', 'NOTIFICATION_SEND_FAILED'),
                ],
                'next_cursor' => 'cursor-2',
            ]),
        ]);

        $page = $proxy->page(new NotificationJournalQuery('queued', 'email', 'cursor-1'));

        self::assertCount(2, $page->entries);
        self::assertSame(431, $page->entries[0]->id);
        self::assertSame('order.created', $page->entries[0]->eventType);
        self::assertSame('email', $page->entries[0]->channel);
        self::assertSame('sender', $page->entries[0]->recipientRole);
        self::assertSame(12, $page->entries[0]->recipientId);
        self::assertSame('queued', $page->entries[0]->status);
        self::assertSame(2, $page->entries[0]->attempts);
        self::assertNull($page->entries[0]->errorCode);
        self::assertSame('NOTIFICATION_SEND_FAILED', $page->entries[1]->errorCode);
        self::assertSame('cursor-2', $page->nextCursor);

        $call = $this->calls[0];
        self::assertSame('GET', $call['method']);
        self::assertStringContainsString('/api/v1/notifications?', $call['url']);
        self::assertStringContainsString('status=queued', $call['url']);
        self::assertStringContainsString('channel=email', $call['url']);
        self::assertStringContainsString('cursor=cursor-1', $call['url']);
        self::assertStringContainsString('limit=20', $call['url']);
        self::assertContains('Authorization: Bearer secret-token', $call['options']['headers'], 'Токен идёт заголовком Bearer');
        self::assertSame(5.0, $call['options']['timeout'], 'Таймаут приходит из конфигурации');
    }

    #[Test]
    public function itOmitsAbsentFilters(): void
    {
        $proxy = $this->proxy([$this->json(['data' => [], 'next_cursor' => null])]);

        $page = $proxy->page(new NotificationJournalQuery());

        self::assertTrue($page->isEmpty());
        self::assertNull($page->nextCursor);
        self::assertStringContainsString('limit=20', $this->calls[0]['url']);
        self::assertStringNotContainsString('status=', $this->calls[0]['url']);
        self::assertStringNotContainsString('cursor=', $this->calls[0]['url']);
    }

    #[Test]
    public function itRetriesJournalRow(): void
    {
        $proxy = $this->proxy([$this->json($this->row(431, 'queued', null))]);

        $entry = $proxy->retry('431');

        self::assertSame(431, $entry->id);
        self::assertSame('queued', $entry->status);

        $call = $this->calls[0];
        self::assertSame('POST', $call['method']);
        self::assertStringContainsString('/api/v1/notifications/431/retry', $call['url']);
    }

    #[Test]
    public function itPassesAlreadySentCodeThrough(): void
    {
        $proxy = $this->proxy([$this->problem(409, 'NOTIFICATION_ALREADY_SENT')]);

        try {
            $proxy->retry('431');
            self::fail('Ожидался отказ сервиса');
        } catch (NotificationServiceRejected $exception) {
            self::assertSame('NOTIFICATION_ALREADY_SENT', $exception->errorCode());
        }

        self::assertCount(1, $this->calls, 'Ответ 4xx не повторяется');
    }

    #[Test]
    public function itPassesNotFoundCodeThrough(): void
    {
        $proxy = $this->proxy([$this->problem(404, 'NOT_FOUND')]);

        try {
            $proxy->retry('9999999');
            self::fail('Ожидался отказ сервиса');
        } catch (NotificationServiceRejected $exception) {
            self::assertSame('NOT_FOUND', $exception->errorCode());
        }
    }

    #[Test]
    public function itReportsHealthyService(): void
    {
        $proxy = $this->proxy([$this->json(['status' => 'ok', 'checks' => ['db' => 'ok']])]);

        $status = $proxy->status();

        self::assertTrue($status->available);
        self::assertSame(NotificationServiceStatus::OK, $status->status);
        self::assertNull($status->errorCode);
        self::assertStringContainsString('/health', $this->calls[0]['url']);
    }

    #[Test]
    public function itReportsDegradedService(): void
    {
        $proxy = $this->proxy([$this->json(['status' => 'degraded', 'checks' => ['broker' => 'degraded']])]);

        $status = $proxy->status();

        self::assertFalse($status->available);
        self::assertSame(NotificationServiceStatus::DEGRADED, $status->status);
    }

    #[Test]
    public function itReportsUnavailableService(): void
    {
        $proxy = $this->proxy([new TransportException('timeout')]);

        $status = $proxy->status();

        self::assertFalse($status->available);
        self::assertSame(NotificationServiceStatus::UNAVAILABLE, $status->status);
        self::assertSame('NOTIFICATION_SERVICE_UNAVAILABLE', $status->errorCode);
        self::assertCount(1, $this->calls);
    }

    #[Test]
    public function itReportsUnavailableServiceWhenNotificationsAreDisabled(): void
    {
        $proxy = $this->proxy([], enabled: false);

        $status = $proxy->status();

        self::assertFalse($status->available);
        self::assertSame('NOTIFICATION_SERVICE_UNAVAILABLE', $status->errorCode);
        self::assertCount(0, $this->calls, 'При выключенных уведомлениях сетевых вызовов нет');
    }

    #[Test]
    public function itRejectsUnexpectedPagePayload(): void
    {
        $proxy = $this->proxy([$this->json(['items' => []])]);

        $this->expectException(NotificationServiceUnavailable::class);

        $proxy->page(new NotificationJournalQuery());
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $id, string $status, ?string $errorCode): array
    {
        return [
            'id' => $id,
            'event_id' => 'event-'.$id,
            'recipient_id' => 12,
            'recipient_role' => 'sender',
            'channel' => 'email',
            'event_type' => 'order.created',
            'status' => $status,
            'attempts' => 2,
            'error_code' => $errorCode,
            'created_at' => '2026-11-23T10:00:00+03:00',
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function json(array $payload, int $status = 200): MockResponse
    {
        return new MockResponse(json_encode($payload, \JSON_THROW_ON_ERROR), ['http_code' => $status]);
    }

    private function problem(int $status, string $code): MockResponse
    {
        return $this->json(['type' => 'about:blank', 'title' => 'Problem', 'status' => $status, 'code' => $code], $status);
    }

    /**
     * @param list<\Throwable|MockResponse> $responses
     */
    private function proxy(array $responses, int $retries = 0, bool $enabled = true): NotificationJournalProxy
    {
        $this->calls = [];

        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$responses): MockResponse {
            $this->calls[] = ['method' => $method, 'url' => $url, 'options' => $options];

            $next = array_shift($responses);
            self::assertNotNull($next, 'Ответов больше, чем запросов');

            if ($next instanceof \Throwable) {
                throw $next;
            }

            return $next;
        });

        return new NotificationJournalProxy(
            new NotifierApiClient($client, 'secret-token', 5.0, $retries, $enabled, new NullLogger()),
        );
    }
}
