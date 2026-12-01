<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\CollectingLogger;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Идентификатор запроса: принимается от клиента или генерируется,
 * всегда есть в заголовке ответа.
 */
final class RequestIdTest extends WebTestCase
{
    private const string UUID_V7_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

    #[Test]
    public function itEchoesValidRequestId(): void
    {
        $client = static::createClient();
        $client->request('GET', '/health', server: ['HTTP_X_REQUEST_ID' => 'client-request-id-42']);

        self::assertResponseIsSuccessful();
        self::assertSame('client-request-id-42', $client->getResponse()->headers->get('X-Request-Id'));

        $body = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        self::assertIsArray($body);
        self::assertSame('client-request-id-42', $body['request_id']);
    }

    #[Test]
    public function itGeneratesRequestIdWhenMissing(): void
    {
        $client = static::createClient();
        $client->request('GET', '/health');

        $requestId = $client->getResponse()->headers->get('X-Request-Id');

        self::assertIsString($requestId);
        self::assertMatchesRegularExpression(self::UUID_V7_PATTERN, $requestId);
    }

    #[Test]
    public function itWritesRequestIdIntoLogContext(): void
    {
        $client = static::createClient();
        $collector = new CollectingLogger();

        // Подменяем внутренний логгер: проверяем, что слушатель и декоратор
        // доводят идентификатор до контекста реальной записи.
        static::getContainer()->set('App\Infrastructure\Http\Logging\RequestIdLogger.inner', $collector);

        $client->request('GET', '/nope', server: ['HTTP_X_REQUEST_ID' => 'log-context-check-1']);

        self::assertResponseStatusCodeSame(404);
        self::assertNotEmpty($collector->records, 'Ожидалась хотя бы одна запись в лог.');
        self::assertSame('log-context-check-1', $collector->records[0]['context']['request_id'] ?? null);
    }

    #[Test]
    public function itReplacesInvalidRequestId(): void
    {
        $client = static::createClient();
        $client->request('GET', '/health', server: ['HTTP_X_REQUEST_ID' => 'bad id with spaces']);

        $requestId = $client->getResponse()->headers->get('X-Request-Id');

        self::assertIsString($requestId);
        self::assertNotSame('bad id with spaces', $requestId);
        self::assertMatchesRegularExpression(self::UUID_V7_PATTERN, $requestId);
    }
}
