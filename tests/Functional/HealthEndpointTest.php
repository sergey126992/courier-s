<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Application\Health\HealthCheckResult;
use App\Application\Health\HealthStatus;
use App\Infrastructure\Health\Probe\HealthProbe;
use App\Infrastructure\Health\Probe\RedisHealthProbe;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Страница состояния: доступна без входа, показывает зависимости,
 * не раскрывает секретов и отвечает 503, когда зависимость недоступна.
 */
final class HealthEndpointTest extends WebTestCase
{
    #[Test]
    public function itReportsHealthyServiceWithoutAuthentication(): void
    {
        $client = static::createClient();
        $client->request('GET', '/health');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('content-type', 'application/json');

        $content = (string) $client->getResponse()->getContent();
        $body = $this->decode($content);

        self::assertSame('ok', $body['status']);
        self::assertSame('ok', $body['checks']['database']['status']);
        self::assertSame('ok', $body['checks']['redis']['status']);
        // Журнал событий создан и пуст: лаг нулевой, состояние ok.
        self::assertSame('ok', $body['checks']['outbox']['status']);
        self::assertStringContainsString('lag=0', (string) $body['checks']['outbox']['detail']);
        self::assertArrayHasKey('checked_at', $body);
        self::assertNotEmpty($body['request_id']);

        self::assertSame($body['request_id'], $client->getResponse()->headers->get('X-Request-Id'));
    }

    #[Test]
    public function itDoesNotLeakSecrets(): void
    {
        $client = static::createClient();
        $client->request('GET', '/health');

        $content = (string) $client->getResponse()->getContent();

        foreach (['redis://', 'postgresql://', 'password', 'REDIS_URL', 'DATABASE_URL', 'courier_s'] as $secret) {
            self::assertStringNotContainsString($secret, $content);
        }
    }

    #[Test]
    public function itReportsFailureWhenDependencyIsDown(): void
    {
        $client = static::createClient();

        static::getContainer()->set(RedisHealthProbe::class, new class implements HealthProbe {
            public function check(): HealthCheckResult
            {
                return new HealthCheckResult('redis', HealthStatus::Fail, 'Redis недоступен.');
            }
        });

        $client->request('GET', '/health');

        self::assertResponseStatusCodeSame(503);

        $body = $this->decode((string) $client->getResponse()->getContent());

        self::assertSame('fail', $body['status']);
        self::assertSame('fail', $body['checks']['redis']['status']);
        self::assertSame('ok', $body['checks']['database']['status']);
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(string $content): array
    {
        $decoded = json_decode($content, true, 512, \JSON_THROW_ON_ERROR);

        self::assertIsArray($decoded);

        return $decoded;
    }
}
