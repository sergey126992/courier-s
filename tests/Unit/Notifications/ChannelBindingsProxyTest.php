<?php

declare(strict_types=1);

namespace App\Tests\Unit\Notifications;

use App\Application\Notifications\NotificationUser;
use App\Domain\Identity\Role;
use App\Infrastructure\Notifications\ChannelBindingsProxy;
use App\Infrastructure\Notifications\NotifierApiClient;
use App\Tests\Support\Notifications\FixedNotifierIdentifiers;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Привязки каналов через MockHttpClient (пункт 37 плана).
 *
 * Экран показывает статус привязки и выпускает deep-link сервисом;
 * собственного домена привязки в монолите нет.
 */
final class ChannelBindingsProxyTest extends TestCase
{
    /**
     * @var list<array{method: string, url: string, options: array<string, mixed>}>
     */
    private array $calls = [];

    #[Test]
    public function itReadsBindings(): void
    {
        $proxy = $this->proxy([
            new MockResponse(json_encode([
                'bindings' => [
                    ['channel' => 'telegram', 'status' => 'verified', 'verified_at' => '2026-11-07T10:02:00Z', 'revoked_at' => null],
                ],
            ], \JSON_THROW_ON_ERROR), ['http_code' => 200]),
        ]);

        $bindings = $proxy->read($this->user());

        self::assertCount(1, $bindings);
        self::assertSame('telegram', $bindings[0]->channel);
        self::assertSame('verified', $bindings[0]->status);
        self::assertStringContainsString('user_id=1', $this->calls[0]['url']);
    }

    #[Test]
    public function itStartsTelegramBinding(): void
    {
        $proxy = $this->proxy([
            new MockResponse(json_encode([
                'deep_link' => 'https://t.me/courier_bot?start=token',
                'expires_at' => '2026-11-07T10:15:00Z',
                'status' => 'pending',
            ], \JSON_THROW_ON_ERROR), ['http_code' => 201]),
        ]);

        $link = $proxy->startTelegram($this->user());

        self::assertSame('https://t.me/courier_bot?start=token', $link->deepLink);
        self::assertSame('pending', $link->status);
        self::assertSame('POST', $this->calls[0]['method']);
        self::assertStringContainsString('/api/v1/channel-bindings/telegram/start', $this->calls[0]['url']);
        self::assertSame(
            ['user_id' => 1],
            json_decode((string) $this->calls[0]['options']['body'], true, 512, \JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @param list<MockResponse> $responses
     */
    private function proxy(array $responses): ChannelBindingsProxy
    {
        $this->calls = [];

        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$responses): MockResponse {
            $this->calls[] = ['method' => $method, 'url' => $url, 'options' => $options];

            $next = array_shift($responses);
            self::assertInstanceOf(MockResponse::class, $next, 'Ответов больше, чем запросов');

            return $next;
        });

        return new ChannelBindingsProxy(
            new NotifierApiClient($client, 'secret-token', 5.0, 0, true, new NullLogger()),
            new FixedNotifierIdentifiers(),
        );
    }

    private function user(): NotificationUser
    {
        return new NotificationUser('0190c3f2-0000-7000-8000-000000000001', Role::Sender);
    }
}
