<?php

declare(strict_types=1);

namespace App\Tests\Unit\Notifications;

use App\Application\Notifications\NotificationUser;
use App\Domain\Identity\Role;
use App\Domain\Notifications\Exception\NotificationServiceRejected;
use App\Domain\Notifications\Exception\NotificationServiceUnavailable;
use App\Infrastructure\Notifications\NotifierApiClient;
use App\Infrastructure\Notifications\PreferencesProxy;
use App\Tests\Support\Notifications\FixedNotifierIdentifiers;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Прокси предпочтений на MockHttpClient (пункт 37 плана).
 *
 * Проверяет контракт сервиса оповещений: путь и параметры запроса, проброс
 * кодов PREFERENCE_* и поведение клиента при таймауте, 5xx и выключенных
 * уведомлениях. Сети тест не касается.
 */
final class PreferencesProxyTest extends TestCase
{
    /**
     * @var list<array{method: string, url: string, options: array<string, mixed>}>
     */
    private array $calls = [];

    #[Test]
    public function itReadsEffectivePreferences(): void
    {
        $proxy = $this->proxy([
            new MockResponse(json_encode([
                'user_id' => 1,
                'preferences' => [
                    ['event_type' => 'order.created', 'channels' => ['email'], 'source' => 'default', 'quiet_hours' => null, 'locale' => 'ru'],
                    ['event_type' => 'order.assigned', 'channels' => ['push', 'telegram'], 'source' => 'user', 'quiet_hours' => ['from' => '22:00', 'to' => '08:00', 'timezone' => 'Europe/Moscow'], 'locale' => 'ru'],
                ],
            ], \JSON_THROW_ON_ERROR), ['http_code' => 200]),
        ]);

        $snapshot = $proxy->read($this->user());

        self::assertSame(['order.created', 'order.assigned'], array_map(static fn ($item): string => $item->eventType, $snapshot->preferences));
        self::assertSame(['email', 'push', 'telegram'], $snapshot->channels());
        self::assertSame('user', $snapshot->preferences[1]->source);
        self::assertSame('Europe/Moscow', $snapshot->quietHours()?->timezone);

        $call = $this->calls[0];
        self::assertSame('GET', $call['method']);
        self::assertStringContainsString('user_id=1', $call['url']);
        self::assertStringContainsString('role=sender', $call['url']);
        self::assertContains('Authorization: Bearer secret-token', $call['options']['headers'], 'Токен передаётся заголовком Bearer');
        self::assertSame(5.0, $call['options']['timeout'], 'Таймаут приходит из конфигурации');
    }

    #[Test]
    public function itSavesWholeSet(): void
    {
        $proxy = $this->proxy([
            new MockResponse(json_encode([
                'user_id' => 1,
                'preferences' => [
                    ['event_type' => 'order.created', 'channels' => ['email', 'push'], 'source' => 'user', 'quiet_hours' => ['from' => '22:00', 'to' => '08:00', 'timezone' => 'UTC'], 'locale' => 'ru'],
                ],
            ], \JSON_THROW_ON_ERROR), ['http_code' => 200]),
        ]);

        $snapshot = $proxy->save($this->user(), [
            new \App\Application\Notifications\PreferenceChange(
                'order.created',
                ['email', 'push'],
                new \App\Application\Notifications\QuietHours('22:00', '08:00', 'UTC'),
            ),
        ]);

        self::assertSame('user', $snapshot->preferences[0]->source);

        $call = $this->calls[0];
        self::assertSame('PATCH', $call['method']);
        self::assertStringContainsString('/api/v1/preferences', $call['url']);
        self::assertSame([
            'user_id' => 1,
            'role' => 'sender',
            'preferences' => [
                [
                    'event_type' => 'order.created',
                    'channels' => ['email', 'push'],
                    'quiet_hours' => ['from' => '22:00', 'to' => '08:00', 'timezone' => 'UTC'],
                ],
            ],
        ], json_decode((string) $call['options']['body'], true, 512, \JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function itPassesServiceValidationCodeThrough(): void
    {
        $proxy = $this->proxy([
            new MockResponse(json_encode(['code' => 'PREFERENCE_INVALID_CHANNEL', 'status' => 422], \JSON_THROW_ON_ERROR), ['http_code' => 422]),
        ]);

        try {
            $proxy->save($this->user(), [new \App\Application\Notifications\PreferenceChange('order.created', ['telegram'])]);
            self::fail('Ожидался отказ сервиса');
        } catch (NotificationServiceRejected $exception) {
            self::assertSame('PREFERENCE_INVALID_CHANNEL', $exception->errorCode());
        }

        self::assertCount(1, $this->calls, 'Ответ 4xx не повторяется');
    }

    #[Test]
    public function itRetriesTransportFailure(): void
    {
        $proxy = $this->proxy([
            new TransportException('timeout'),
            new MockResponse(json_encode(['user_id' => 1, 'preferences' => []], \JSON_THROW_ON_ERROR), ['http_code' => 200]),
        ], retries: 1);

        self::assertSame([], $proxy->read($this->user())->preferences);
        self::assertCount(2, $this->calls, 'После таймаута клиент повторяет запрос');
    }

    #[Test]
    public function itRetriesServerErrors(): void
    {
        $proxy = $this->proxy([
            new MockResponse('', ['http_code' => 500]),
            new MockResponse(json_encode(['user_id' => 1, 'preferences' => []], \JSON_THROW_ON_ERROR), ['http_code' => 200]),
        ], retries: 1);

        self::assertSame([], $proxy->read($this->user())->preferences);
        self::assertCount(2, $this->calls);
    }

    #[Test]
    public function itReportsUnavailableAfterAllAttempts(): void
    {
        $proxy = $this->proxy([
            new TransportException('timeout'),
            new TransportException('timeout'),
            new TransportException('timeout'),
        ], retries: 2);

        $this->expectException(NotificationServiceUnavailable::class);

        try {
            $proxy->read($this->user());
        } finally {
            self::assertCount(3, $this->calls, 'Число попыток равно повторам плюс один');
        }
    }

    #[Test]
    public function itDoesNotCallServiceWhenNotificationsAreDisabled(): void
    {
        $proxy = $this->proxy([], enabled: false);

        try {
            $proxy->read($this->user());
            self::fail('Ожидалась недоступность сервиса');
        } catch (NotificationServiceUnavailable $exception) {
            self::assertSame('NOTIFICATION_SERVICE_UNAVAILABLE', $exception->errorCode());
        }

        self::assertCount(0, $this->calls, 'При выключенных уведомлениях сетевых вызовов нет');
    }

    /**
     * @param list<\Throwable|MockResponse> $responses
     */
    private function proxy(array $responses, int $retries = 0, bool $enabled = true): PreferencesProxy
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

        return new PreferencesProxy(
            new NotifierApiClient($client, 'secret-token', 5.0, $retries, $enabled, new NullLogger()),
            new FixedNotifierIdentifiers(),
        );
    }

    private function user(): NotificationUser
    {
        return new NotificationUser('0190c3f2-0000-7000-8000-000000000001', Role::Sender);
    }
}
