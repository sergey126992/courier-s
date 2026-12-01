<?php

declare(strict_types=1);

namespace App\Tests\Functional\Reporting;

use App\Domain\Identity\Role;
use App\Tests\Support\IdentityScenarioTrait;
use App\Tests\Support\Reporting\ReportDatasetTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * HTTP-контракт отчёта по заказам (ЧТЗ 8.1–8.5, 9.1).
 *
 * Проверяются ровно те коды, которые перечислены в разделе 8.4, и состав
 * полей успешного ответа: три строки разреза, дублирование блока курьеров,
 * деньги в минорных единицах.
 */
final class OrderReportEndpointTest extends WebTestCase
{
    use IdentityScenarioTrait;
    use ReportDatasetTrait;

    private const string PERIOD = '?from=2026-11-01T00%3A00%3A00%2B03%3A00&to=2026-12-01T00%3A00%3A00%2B03%3A00';

    #[Test]
    public function itReturnsReportForAdmin(): void
    {
        $client = static::createClient();
        $this->seedReportDataset();
        $token = $this->tokenFor($client, 'report-admin@example.com', Role::Admin);

        $client->request('GET', '/api/v1/reports/orders'.self::PERIOD, server: $this->jsonHeaders($token));

        self::assertResponseStatusCodeSame(200);
        $body = $this->decode($client);

        self::assertSame('2026-11-01T00:00:00+03:00', $body['period']['from']);
        self::assertSame('2026-12-01T00:00:00+03:00', $body['period']['to']);
        self::assertSame(30, $body['period']['days']);
        self::assertSame('RUB', $body['currency']);

        self::assertSame(6, $body['totals']['orders_created']);
        self::assertSame(1, $body['totals']['orders_cancelled']);
        self::assertSame(4, $body['totals']['orders_delivered']);
        self::assertSame(120000, $body['totals']['revenue']);
        self::assertSame(30000, $body['totals']['average_check']);
        self::assertSame(3, $body['totals']['active_couriers']);

        self::assertCount(3, $body['by_transport']);
        self::assertSame(
            ['on_foot', 'light', 'car'],
            array_column($body['by_transport'], 'transport_type'),
        );

        foreach ($body['by_transport'] as $row) {
            self::assertSame(
                ['transport_type', 'orders_created', 'orders_delivered', 'revenue', 'share_percent', 'rank'],
                array_keys($row),
            );
        }

        // Блок курьеров дублирует итоги намеренно (ЧТЗ 8.3).
        self::assertSame($body['totals']['active_couriers'], $body['couriers']['active_couriers']);
        self::assertSame($body['totals']['deliveries_per_courier'], $body['couriers']['deliveries_per_courier']);
        self::assertEqualsWithDelta(32.5, (float) $body['couriers']['shift_hours'], 0.0001);
    }

    #[Test]
    public function itRequiresAuthentication(): void
    {
        $client = static::createClient();

        $client->request('GET', '/api/v1/reports/orders', server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(401);
    }

    /**
     * @return iterable<string, array{Role}>
     */
    public static function nonAdminRoles(): iterable
    {
        yield 'отправитель' => [Role::Sender];
        yield 'курьер' => [Role::Courier];
        yield 'диспетчер' => [Role::Dispatcher];
    }

    #[Test]
    #[DataProvider('nonAdminRoles')]
    public function itForbidsNonAdminRoles(Role $role): void
    {
        $client = static::createClient();
        $token = $this->tokenFor($client, 'report-'.$role->value.'@example.com', $role);

        $client->request('GET', '/api/v1/reports/orders'.self::PERIOD, server: $this->jsonHeaders($token));

        self::assertResponseStatusCodeSame(403);
        self::assertSame('ACCESS_DENIED', $this->decode($client)['code']);
    }

    #[Test]
    public function itRejectsReversedPeriod(): void
    {
        $client = static::createClient();
        $token = $this->tokenFor($client, 'report-reversed@example.com', Role::Admin);

        $client->request(
            'GET',
            '/api/v1/reports/orders?from=2026-12-01T00%3A00%3A00%2B03%3A00&to=2026-11-01T00%3A00%3A00%2B03%3A00',
            server: $this->jsonHeaders($token),
        );

        self::assertResponseStatusCodeSame(422);
        $body = $this->decode($client);
        self::assertSame('VALIDATION_FAILED', $body['code']);
        self::assertSame('to', $body['errors'][0]['field']);
    }

    #[Test]
    public function itRejectsBrokenDate(): void
    {
        $client = static::createClient();
        $token = $this->tokenFor($client, 'report-broken@example.com', Role::Admin);

        $client->request('GET', '/api/v1/reports/orders?from=not-a-date', server: $this->jsonHeaders($token));

        self::assertResponseStatusCodeSame(422);
        self::assertSame('from', $this->decode($client)['errors'][0]['field']);
    }

    #[Test]
    public function itRejectsTooLongPeriod(): void
    {
        $client = static::createClient();
        $token = $this->tokenFor($client, 'report-long@example.com', Role::Admin);

        $client->request(
            'GET',
            '/api/v1/reports/orders?from=2024-01-01T00%3A00%3A00%2B03%3A00&to=2026-12-01T00%3A00%3A00%2B03%3A00',
            server: $this->jsonHeaders($token),
        );

        self::assertResponseStatusCodeSame(422);
        $body = $this->decode($client);
        self::assertSame('REPORT_PERIOD_TOO_LONG', $body['code']);
        self::assertSame('to', $body['errors'][0]['field']);
    }

    #[Test]
    public function itRejectsMixedCurrencies(): void
    {
        $client = static::createClient();
        $this->seedReportDataset();
        $this->reportOrder('a9', 'car', 1000, 10, '2026-11-15T10:00:00+03:00', 'created', null, 'USD');
        $token = $this->tokenFor($client, 'report-currency@example.com', Role::Admin);

        $client->request('GET', '/api/v1/reports/orders'.self::PERIOD, server: $this->jsonHeaders($token));

        self::assertResponseStatusCodeSame(409);
        self::assertSame('REPORT_CURRENCY_MISMATCH', $this->decode($client)['code']);
    }

    #[Test]
    public function itLimitsReadRate(): void
    {
        $client = static::createClient();
        // Счётчики лимита живут в кэше ядра: без этого каждый запрос начинал бы с нуля.
        $client->disableReboot();
        $token = $this->tokenFor($client, 'report-limited@example.com', Role::Admin);

        $limit = (int) self::getContainer()->getParameter('courier.rate_limits.reports_read.limit');

        for ($attempt = 1; $attempt <= $limit; ++$attempt) {
            $client->request('GET', '/api/v1/reports/orders', server: $this->jsonHeaders($token));
            self::assertResponseStatusCodeSame(200, 'Запрос '.$attempt.' в пределах лимита');
        }

        $client->request('GET', '/api/v1/reports/orders', server: $this->jsonHeaders($token));

        self::assertResponseStatusCodeSame(429);
        self::assertSame('RATE_LIMITED', $this->decode($client)['code']);
        self::assertTrue($client->getResponse()->headers->has('Retry-After'));
    }

    #[Test]
    public function itQueuesHeavyReport(): void
    {
        $client = static::createClient();
        $this->seedReportDataset();
        $token = $this->tokenFor($client, 'report-async@example.com', Role::Admin);

        $client->request('GET', '/api/v1/reports/orders'.self::PERIOD.'&mode=async', server: $this->jsonHeaders($token));

        self::assertResponseStatusCodeSame(202);
        $body = $this->decode($client);
        self::assertSame('queued', $body['data']['status']);
        self::assertNotSame('', $body['data']['report_id']);
    }

    /**
     * @return array<string, string>
     */
    private function jsonHeaders(string $token): array
    {
        return [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
        ];
    }

    private function tokenFor(KernelBrowser $client, string $email, Role $role): string
    {
        $this->createUserWithRole($email, $role);

        return $this->login($client, $email);
    }
}
