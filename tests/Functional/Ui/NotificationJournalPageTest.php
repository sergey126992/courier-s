<?php

declare(strict_types=1);

namespace App\Tests\Functional\Ui;

use App\Domain\Identity\Role;
use App\Infrastructure\Notifications\NotifierApiClient;
use App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord;
use App\Tests\Support\IdentityScenarioTrait;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Страница администратора «Журнал уведомлений сервиса» (US-15, пункт 37).
 *
 * Источник данных — сервис оповещений, поэтому клиент подменяется
 * `MockHttpClient`: тест видит ровно те запросы, которые ушли бы в сеть, и не
 * ходит наружу. Проверяются доступ по праву `REPORT_VIEW`, фильтры и курсор,
 * повтор строки с кодами сервиса, недоступность сервиса и отсутствие токена
 * в разметке.
 */
final class NotificationJournalPageTest extends WebTestCase
{
    use IdentityScenarioTrait;

    private const string PAGE = '/admin/notifications';

    /**
     * @var list<array{method: string, url: string}>
     */
    private array $calls = [];

    /**
     * @var list<MockResponse|\Throwable>
     */
    private array $responses = [];

    #[Test]
    public function itShowsServiceJournalForAdmin(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $this->signIn($client, 'journal-admin@example.com', Role::Admin);

        $this->installService([
            $this->json(['status' => 'ok', 'checks' => ['db' => 'ok']]),
            $this->json([
                'data' => [$this->row(431, 'queued', null)],
                'next_cursor' => 'cursor-2',
            ]),
        ]);

        $crawler = $client->request('GET', self::PAGE.'?status=queued&channel=email');

        self::assertResponseIsSuccessful();

        $html = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Журнал уведомлений сервиса', $html);

        // Строки журнала обязаны быть разметкой внутри области, а не значением
        // HTML-атрибута: `content="..."` показывал пустую область.
        $region = $crawler->filter('[role="region"]');
        self::assertSame(1, $region->count(), 'Область журнала отрисована');
        self::assertNull($region->attr('content'), 'Содержимое не должно попадать в HTML-атрибут');
        self::assertStringNotContainsString('content="&lt;', $html);

        $rows = $region->filter('li');
        self::assertGreaterThan(0, $rows->count(), 'В области журнала есть строки');
        self::assertStringContainsString('order.created', $region->text());
        self::assertStringContainsString('#431', $region->text());
        self::assertStringContainsString('В очереди', $region->text());
        self::assertStringContainsString('Повторить', $region->text());
        self::assertStringContainsString('cursor=cursor-2', $html, 'Ссылка на следующую страницу несёт курсор');
        self::assertStringNotContainsString('local-service-token', $html, 'Токен сервиса не попадает в разметку');
        self::assertStringNotContainsString('notifier-api', $html, 'Адрес сервиса не попадает в разметку');

        self::assertSame('GET', $this->calls[0]['method']);
        self::assertStringContainsString('/health', $this->calls[0]['url']);
        self::assertStringContainsString('/api/v1/notifications', $this->calls[1]['url']);
        self::assertStringContainsString('status=queued', $this->calls[1]['url']);
        self::assertStringContainsString('channel=email', $this->calls[1]['url']);
    }

    #[Test]
    public function itKeepsPageReadableWhenServiceIsUnavailable(): void
    {
        $client = static::createClient();
        $this->signIn($client, 'journal-offline@example.com', Role::Admin);

        // В тестовом окружении уведомления выключены: сетевых вызовов нет.
        $client->request('GET', self::PAGE);

        self::assertResponseIsSuccessful();

        $html = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Сервис оповещений недоступен', $html);
        self::assertStringNotContainsString('Повторить', $html, 'Без сервиса действий нет');
        self::assertStringNotContainsString('local-service-token', $html);
    }

    #[Test]
    public function itRetriesRowAndReportsSuccess(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $this->signIn($client, 'journal-retry@example.com', Role::Admin);

        $this->installService([
            $this->json(['status' => 'ok', 'checks' => []]),
            $this->json(['data' => [$this->row(431, 'queued', null)], 'next_cursor' => null]),
            $this->json($this->row(431, 'queued', null)),
            $this->json(['status' => 'ok', 'checks' => []]),
            $this->json(['data' => [], 'next_cursor' => null]),
        ]);

        $token = $this->retryToken($client);

        $client->request('POST', self::PAGE.'/431/retry', ['_token' => $token]);

        self::assertResponseRedirects(self::PAGE);
        self::assertSame('POST', $this->calls[2]['method']);
        self::assertStringContainsString('/api/v1/notifications/431/retry', $this->calls[2]['url']);

        $client->followRedirect();

        self::assertResponseIsSuccessful();
        self::assertStringContainsString(
            'Строка возвращена в повтор',
            (string) $client->getResponse()->getContent(),
        );
    }

    #[Test]
    public function itReportsAlreadySentRow(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $this->signIn($client, 'journal-sent@example.com', Role::Admin);

        $this->installService([
            $this->json(['status' => 'ok', 'checks' => []]),
            $this->json(['data' => [$this->row(431, 'sent', null)], 'next_cursor' => null]),
            $this->problem(409, 'NOTIFICATION_ALREADY_SENT'),
            $this->json(['status' => 'ok', 'checks' => []]),
            $this->json(['data' => [], 'next_cursor' => null]),
        ]);

        $token = $this->retryToken($client);

        $client->request('POST', self::PAGE.'/431/retry', ['_token' => $token]);

        self::assertResponseRedirects(self::PAGE);

        $client->followRedirect();

        self::assertStringContainsString(
            'Уведомление уже отправлено',
            (string) $client->getResponse()->getContent(),
        );
    }

    #[Test]
    public function itReportsMissingRow(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $this->signIn($client, 'journal-missing@example.com', Role::Admin);

        $this->installService([
            $this->json(['status' => 'ok', 'checks' => []]),
            $this->json(['data' => [$this->row(9999999, 'failed', 'NOTIFICATION_SEND_FAILED')], 'next_cursor' => null]),
            $this->problem(404, 'NOT_FOUND'),
            $this->json(['status' => 'ok', 'checks' => []]),
            $this->json(['data' => [], 'next_cursor' => null]),
        ]);

        $token = $this->retryToken($client);

        $client->request('POST', self::PAGE.'/9999999/retry', ['_token' => $token]);

        self::assertResponseRedirects(self::PAGE);

        $client->followRedirect();

        self::assertStringContainsString(
            'Такой строки в сервисе нет',
            (string) $client->getResponse()->getContent(),
        );
    }

    #[Test]
    public function itReturnsProblemJsonWhenRetryHitsUnavailableService(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $this->signIn($client, 'journal-json@example.com', Role::Admin);

        // Проверка здоровья и журнал проходят, а повтор уже не проходит:
        // API-подобный вызов получает 503 problem+json без внутреннего текста.
        $this->installService([
            $this->json(['status' => 'ok', 'checks' => []]),
            $this->json(['data' => [$this->row(431, 'failed', 'NOTIFICATION_SEND_FAILED')], 'next_cursor' => null]),
            new TransportException('timeout'),
        ]);

        $token = $this->retryToken($client);

        $client->request(
            'POST',
            self::PAGE.'/431/retry',
            ['_token' => $token],
            server: ['HTTP_ACCEPT' => 'application/json'],
        );

        self::assertResponseStatusCodeSame(503);
        self::assertStringStartsWith(
            'application/problem+json',
            (string) $client->getResponse()->headers->get('Content-Type'),
        );

        $content = (string) $client->getResponse()->getContent();
        $body = json_decode($content, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame('NOTIFICATION_SERVICE_UNAVAILABLE', $body['code']);
        self::assertStringNotContainsString('local-service-token', $content);
        self::assertStringNotContainsString('notifier-api', $content);
    }

    #[Test]
    public function itForbidsJournalToOtherRoles(): void
    {
        $client = static::createClient();
        $this->signIn($client, 'journal-courier@example.com', Role::Courier);

        $client->request('GET', self::PAGE);

        self::assertResponseStatusCodeSame(403);
    }

    private function signIn(KernelBrowser $client, string $email, Role $role): void
    {
        $userId = $this->createUserWithRole($email, $role);

        $user = self::getContainer()->get('doctrine')->getManager()
            ->getRepository(UserRecord::class)
            ->find($userId);
        self::assertNotNull($user);

        $client->loginUser($user);
    }

    /**
     * Токен берётся из формы повтора: так проверяется тот путь, которым идёт
     * настоящий администратор, а не токен, выпущенный в обход страницы.
     */
    private function retryToken(KernelBrowser $client): string
    {
        $client->request('GET', self::PAGE);

        self::assertResponseIsSuccessful();

        $html = (string) $client->getResponse()->getContent();
        self::assertSame(1, preg_match('/name="_token" value="([^"]+)"/', $html, $matches), 'Форма повтора содержит CSRF-токен');

        return $matches[1];
    }

    /**
     * @param list<MockResponse|\Throwable> $responses
     */
    private function installService(array $responses): void
    {
        $this->calls = [];
        $this->responses = $responses;

        $http = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            $this->calls[] = ['method' => $method, 'url' => $url];

            $next = array_shift($this->responses);
            self::assertNotNull($next, 'Ответов больше, чем вызовов сервиса');

            if ($next instanceof \Throwable) {
                throw $next;
            }

            return $next;
        });

        self::getContainer()->set(
            NotifierApiClient::class,
            new NotifierApiClient($http, 'local-service-token', 1.0, 0, true, new NullLogger()),
        );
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
}
