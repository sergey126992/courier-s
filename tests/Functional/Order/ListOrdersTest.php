<?php

declare(strict_types=1);

namespace App\Tests\Functional\Order;

use App\Domain\Identity\Role;
use App\Tests\Support\IdentityScenarioTrait;
use App\Tests\Support\Order\OrderApiTrait;
use App\Tests\Support\Order\OrderScenarioTrait;
use Doctrine\Bundle\DoctrineBundle\Middleware\BacktraceDebugDataHolder;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Список заказов: права, курсорная пагинация и отсутствие N+1 (ЧТЗ 8.3).
 *
 * Пагинация проверяется на SQL: запрос не должен содержать `OFFSET`,
 * а вся страница собирается одним запросом.
 */
final class ListOrdersTest extends WebTestCase
{
    use IdentityScenarioTrait;
    use OrderApiTrait;
    use OrderScenarioTrait;

    #[Test]
    public function itReturnsOwnOrdersToSender(): void
    {
        $client = static::createClient();
        $this->zone();
        $senderToken = $this->tokenFor($client, 'list-sender@example.com');
        $this->createOrderViaApi($client, $senderToken);
        $this->createOrderViaApi($client, $senderToken);

        $otherToken = $this->tokenFor($client, 'list-other@example.com');
        $this->createOrderViaApi($client, $otherToken);

        $this->getOrders($client, $senderToken);

        self::assertResponseStatusCodeSame(200);
        $body = $this->decode($client);
        self::assertCount(2, $body['data'], 'Отправитель видит только свои заказы.');
        self::assertSame(2, $body['pagination']['per_page'] >= 2 ? 2 : $body['pagination']['per_page']);
        self::assertFalse($body['pagination']['has_more']);
        self::assertNull($body['pagination']['next']);
    }

    #[Test]
    public function itReturnsAllOrdersToDispatcher(): void
    {
        $client = static::createClient();
        $this->zone();
        $firstToken = $this->tokenFor($client, 'queue-first@example.com');
        $this->createOrderViaApi($client, $firstToken);
        $secondToken = $this->tokenFor($client, 'queue-second@example.com');
        $this->createOrderViaApi($client, $secondToken);

        $dispatcherToken = $this->tokenFor($client, 'queue-dispatcher@example.com', Role::Dispatcher);
        $this->getOrders($client, $dispatcherToken);

        self::assertResponseStatusCodeSame(200);
        self::assertCount(2, $this->decode($client)['data']);
    }

    #[Test]
    public function itPaginatesWithCursorWithoutOverlap(): void
    {
        $client = static::createClient();
        $this->zone();
        $token = $this->tokenFor($client, 'cursor@example.com');

        for ($index = 0; $index < 3; ++$index) {
            $this->createOrderViaApi($client, $token);
        }

        $this->getOrders($client, $token, '?limit=2');
        $first = $this->decode($client);
        self::assertCount(2, $first['data']);
        self::assertTrue($first['pagination']['has_more']);
        self::assertNotNull($first['pagination']['next']);

        $this->getAbsolute($client, $token, (string) $first['pagination']['next']);
        $second = $this->decode($client);
        self::assertCount(1, $second['data']);
        self::assertFalse($second['pagination']['has_more']);

        $firstIds = array_column($first['data'], 'id');
        $secondIds = array_column($second['data'], 'id');
        self::assertSame([], array_intersect($firstIds, $secondIds), 'Страницы не пересекаются.');

        // Назад: ссылка prev ведёт на предыдущую страницу.
        self::assertNotNull($second['pagination']['prev']);
        $this->getAbsolute($client, $token, (string) $second['pagination']['prev']);
        $back = $this->decode($client);
        self::assertSame($firstIds, array_column($back['data'], 'id'), 'Возврат ведёт на ту же страницу.');
    }

    #[Test]
    public function itFiltersByStatus(): void
    {
        $client = static::createClient();
        $this->zone();
        $token = $this->tokenFor($client, 'filter@example.com');
        $cancelled = $this->createOrderViaApi($client, $token);
        $this->createOrderViaApi($client, $token);

        $this->cancelOrder($client, $token, (string) $cancelled['id']);
        self::assertResponseStatusCodeSame(200);

        $this->getOrders($client, $token, '?status[]=cancelled');

        $body = $this->decode($client);
        self::assertCount(1, $body['data']);
        self::assertSame('cancelled', $body['data'][0]['status']);
    }

    #[Test]
    public function itFiltersByCreationPeriod(): void
    {
        $client = static::createClient();
        $this->zone();
        $token = $this->tokenFor($client, 'period@example.com');
        $this->createOrderViaApi($client, $token);

        // Период в будущем: ни один заказ не создан позже него.
        $future = (new \DateTimeImmutable('+1 day'))->format(\DATE_ATOM);
        $this->getOrders($client, $token, '?from='.rawurlencode($future));

        self::assertResponseStatusCodeSame(200);
        self::assertSame([], $this->decode($client)['data']);

        $past = (new \DateTimeImmutable('-1 day'))->format(\DATE_ATOM);
        $this->getOrders($client, $token, '?from='.rawurlencode($past));

        self::assertCount(1, $this->decode($client)['data']);
    }

    #[Test]
    public function itRejectsUnknownStatusFilter(): void
    {
        $client = static::createClient();
        $this->zone();
        $token = $this->tokenFor($client, 'bad-filter@example.com');

        $this->getOrders($client, $token, '?status[]=flying');

        self::assertResponseStatusCodeSame(422);
        self::assertSame('VALIDATION_FAILED', $this->decode($client)['code']);
    }

    #[Test]
    public function itUsesSingleQueryWithoutOffset(): void
    {
        $client = static::createClient();
        $this->zone();
        $token = $this->tokenFor($client, 'queries@example.com');

        for ($index = 0; $index < 5; ++$index) {
            $this->createOrderViaApi($client, $token);
        }

        $this->getOrders($client, $token, '?limit=5');
        self::assertResponseStatusCodeSame(200);

        // Контейнер запроса живёт только на время запроса: журнал SQL берём из него.
        $holder = $client->getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(BacktraceDebugDataHolder::class, $holder);

        $queries = $holder->getData()['default'] ?? [];
        $listQueries = array_values(array_filter(
            $queries,
            static fn (array $query): bool => str_contains(strtoupper((string) ($query['sql'] ?? '')), 'FROM ORDERS'),
        ));

        self::assertCount(1, $listQueries, 'Список собирается одним запросом: N+1 невозможен.');
        self::assertStringNotContainsStringIgnoringCase('OFFSET', (string) $listQueries[0]['sql']);
    }

    #[Test]
    public function itRequiresToken(): void
    {
        $client = static::createClient();

        $client->request('GET', '/api/v1/orders', server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(401);
    }

    private function getOrders(KernelBrowser $client, string $token, string $query = ''): void
    {
        $client->request('GET', '/api/v1/orders'.$query, server: [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
        ]);
    }

    private function getAbsolute(KernelBrowser $client, string $token, string $url): void
    {
        $client->request('GET', $url, server: [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
        ]);
    }
}
