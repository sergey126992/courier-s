<?php

declare(strict_types=1);

namespace App\Tests\Functional\Pricing;

use App\Domain\Identity\LightTransportKind;
use App\Domain\Identity\Role;
use App\Tests\Support\IdentityScenarioTrait;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Предварительный расчёт через API (ЧТЗ «Расчёт стоимости и ETA», раздел 7).
 *
 * Тест не дублирует тарифы: пределы веса и радиуса читаются из конфигурации
 * `courier.pricing`, поэтому изменение ставок не ломает проверки.
 */
final class EstimateEndpointTest extends WebTestCase
{
    use IdentityScenarioTrait;

    private const string CODES = 'base|distance|surge|parking';

    #[Test]
    #[DataProvider('transports')]
    public function itCalculatesForEveryTransport(string $transport, ?string $kind): void
    {
        $client = static::createClient();
        $token = $this->senderToken($client);

        $this->requestJson($client, 'POST', '/api/v1/estimates', $this->payload($transport, $kind, 1.5, 1000), $token);

        self::assertResponseStatusCodeSame(200);

        $data = $this->decode($client);
        self::assertSame($transport, $data['transport']);
        self::assertSame($kind, $data['light_vehicle_kind']);
        self::assertSame(1.5, $data['distance_km']);
        self::assertGreaterThan(0, $data['eta_minutes']);
        self::assertSame('RUB', $data['price']['currency']);
        self::assertGreaterThan(0, $data['price']['amount']);
        $this->assertBreakdownMatchesTotal($data);

        $codes = array_column($data['breakdown'], 'code');
        self::assertContains('base', $codes, 'Базовая ставка присутствует всегда.');
        self::assertContains('distance', $codes, 'Стоимость за километры присутствует всегда.');
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function transports(): iterable
    {
        yield 'пеший' => ['on_foot', null];
        yield 'лёгкий (велосипед)' => ['light', LightTransportKind::Bicycle->value];
        yield 'лёгкий (самокат)' => ['light', LightTransportKind::Scooter->value];
        yield 'лёгкий (электросамокат)' => ['light', LightTransportKind::EScooter->value];
        yield 'лёгкий (электровелосипед)' => ['light', LightTransportKind::EBike->value];
        yield 'автомобиль' => ['car', null];
    }

    #[Test]
    public function itIsDeterministic(): void
    {
        $client = static::createClient();
        $token = $this->senderToken($client);
        $payload = $this->payload('light', LightTransportKind::EScooter->value, 3.7, 2500);

        $this->requestJson($client, 'POST', '/api/v1/estimates', $payload, $token);
        $first = $this->decode($client);

        $this->requestJson($client, 'POST', '/api/v1/estimates', $payload, $token);
        $second = $this->decode($client);

        self::assertSame($first, $second, 'Повторный расчёт с теми же данными даёт тот же результат.');
    }

    #[Test]
    public function itRejectsParcelHeavierThanTransportAllows(): void
    {
        $client = static::createClient();
        $token = $this->senderToken($client);
        $limit = $this->intParam('courier.pricing.transports.on_foot.max_weight_grams');

        $this->requestJson($client, 'POST', '/api/v1/estimates', $this->payload('on_foot', null, 1.0, $limit + 2400), $token);

        self::assertResponseStatusCodeSame(422);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');

        $data = $this->decode($client);
        self::assertSame('PARCEL_TOO_HEAVY_FOR_TRANSPORT', $data['code']);

        $error = $data['errors'][0];
        self::assertSame('parcel.weight_grams', $error['field']);
        self::assertSame($limit, $error['max_weight_grams']);
        self::assertSame('on_foot', $error['transport']);
        self::assertNotSame('', (string) $error['message']);
    }

    #[Test]
    public function itRejectsDistanceOverTransportRadius(): void
    {
        $client = static::createClient();
        $token = $this->senderToken($client);
        $radius = $this->floatParam('courier.pricing.transports.car.max_radius_km');

        $this->requestJson($client, 'POST', '/api/v1/estimates', $this->payload('car', null, $radius + 5.0, 1000), $token);

        self::assertResponseStatusCodeSame(422);

        $data = $this->decode($client);
        self::assertSame('PARCEL_OUTSIDE_DELIVERY_RADIUS', $data['code']);

        $error = $data['errors'][0];
        self::assertSame('distance_km', $error['field']);
        self::assertSame($radius, (float) $error['radius_km']);
        self::assertSame('car', $error['transport']);
    }

    #[Test]
    public function itRejectsLightTransportWithoutKind(): void
    {
        $client = static::createClient();
        $token = $this->senderToken($client);

        $this->requestJson($client, 'POST', '/api/v1/estimates', $this->payload('light', null, 1.0, 1000), $token);

        self::assertResponseStatusCodeSame(422);
        self::assertValidationField($this->decode($client), 'light_vehicle_kind');
    }

    #[Test]
    public function itRejectsKindForOtherTransport(): void
    {
        $client = static::createClient();
        $token = $this->senderToken($client);

        $this->requestJson(
            $client,
            'POST',
            '/api/v1/estimates',
            $this->payload('on_foot', LightTransportKind::Bicycle->value, 1.0, 1000),
            $token,
        );

        self::assertResponseStatusCodeSame(422);
        self::assertValidationField($this->decode($client), 'light_vehicle_kind');
    }

    #[Test]
    public function itRejectsUnknownTransport(): void
    {
        $client = static::createClient();
        $token = $this->senderToken($client);

        $this->requestJson($client, 'POST', '/api/v1/estimates', $this->payload('rocket', null, 1.0, 1000), $token);

        self::assertResponseStatusCodeSame(422);
        self::assertValidationField($this->decode($client), 'transport');
    }

    #[Test]
    public function itRejectsZeroWeight(): void
    {
        $client = static::createClient();
        $token = $this->senderToken($client);

        $this->requestJson($client, 'POST', '/api/v1/estimates', $this->payload('on_foot', null, 1.0, 0), $token);

        self::assertResponseStatusCodeSame(422);
        self::assertValidationField($this->decode($client), 'parcel.weight_grams');
    }

    #[Test]
    public function itRequiresToken(): void
    {
        $client = static::createClient();

        $this->requestJson($client, 'POST', '/api/v1/estimates', $this->payload('on_foot', null, 1.0, 1000));

        self::assertResponseStatusCodeSame(401);
        self::assertSame('UNAUTHORIZED', $this->decode($client)['code']);
    }

    #[Test]
    public function itRejectsUnverifiedSender(): void
    {
        $client = static::createClient();
        $userId = $this->registerUser('estimate-unverified@example.com');
        $this->verifyUser($userId);
        $token = $this->login($client, 'estimate-unverified@example.com');

        // Подтверждение снято уже после выдачи токена: доменное правило
        // проверяется по состоянию аккаунта, а не по содержимому токена.
        $this->connection()->executeStatement('UPDATE users SET email_verified_at = NULL WHERE id = :id', ['id' => $userId]);

        $this->requestJson($client, 'POST', '/api/v1/estimates', $this->payload('on_foot', null, 1.0, 1000), $token);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('EMAIL_NOT_VERIFIED', $this->decode($client)['code']);
    }

    #[Test]
    public function itRejectsRoleWithoutEstimateRight(): void
    {
        $client = static::createClient();

        $this->createUserWithRole('estimate-courier@example.com', Role::Courier);
        $token = $this->login($client, 'estimate-courier@example.com');

        $this->requestJson($client, 'POST', '/api/v1/estimates', $this->payload('on_foot', null, 1.0, 1000), $token);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('ACCESS_DENIED', $this->decode($client)['code']);
    }

    #[Test]
    public function itDoesNotPersistAnything(): void
    {
        $client = static::createClient();

        $token = $this->senderToken($client);

        $before = $this->rowCounts();

        $this->requestJson($client, 'POST', '/api/v1/estimates', $this->payload('car', null, 2.0, 1000), $token);
        self::assertResponseStatusCodeSame(200);

        self::assertSame($before, $this->rowCounts(), 'Расчёт ничего не записывает в базу.');
    }

    #[Test]
    public function itLimitsRequestsPerUser(): void
    {
        $client = static::createClient();
        // Счётчики лимитов в тестах хранятся в памяти процесса.
        $client->disableReboot();
        $token = $this->senderToken($client);
        $limit = $this->intParam('courier.rate_limits.estimate.limit');

        for ($attempt = 1; $attempt <= $limit; ++$attempt) {
            $this->requestJson($client, 'POST', '/api/v1/estimates', $this->payload('on_foot', null, 1.0, 1000), $token);
            self::assertResponseStatusCodeSame(200, \sprintf('Запрос %d ещё в пределах лимита.', $attempt));
        }

        $this->requestJson($client, 'POST', '/api/v1/estimates', $this->payload('on_foot', null, 1.0, 1000), $token);

        self::assertResponseStatusCodeSame(429);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
        self::assertSame('RATE_LIMITED', $this->decode($client)['code']);
        self::assertTrue($client->getResponse()->headers->has('Retry-After'));
        self::assertGreaterThan(0, (int) $client->getResponse()->headers->get('Retry-After'));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function assertBreakdownMatchesTotal(array $data): void
    {
        $sum = 0;

        foreach ($data['breakdown'] as $line) {
            self::assertMatchesRegularExpression('/^('.self::CODES.')$/', (string) $line['code']);
            self::assertNotSame('', (string) $line['label']);
            // Контракт ЧТЗ: сумма строки — целое число минорных единиц,
            // валюта указана один раз в итоговой цене.
            self::assertIsInt($line['amount'], 'Сумма строки разбивки — целое число минорных единиц.');
            $sum += $line['amount'];
        }

        self::assertIsInt($data['price']['amount']);
        self::assertIsString($data['price']['currency']);

        self::assertSame($data['price']['amount'], $sum, 'Итог равен сумме строк разбивки.');
    }

    /**
     * @param array<string, mixed> $data
     */
    private function assertValidationField(array $data, string $field): void
    {
        self::assertSame('VALIDATION_FAILED', $data['code']);
        self::assertContains($field, array_column($data['errors'], 'field'));
    }

    private function senderToken(KernelBrowser $client): string
    {
        $userId = $this->registerUser('estimate@example.com');
        $this->verifyUser($userId);

        return $this->login($client, 'estimate@example.com');
    }

    /**
     * Тело запроса по контракту раздела 7 ЧТЗ.
     *
     * @return array<string, mixed>
     */
    private function payload(string $transport, ?string $kind, float $distanceKm, int $weightGrams): array
    {
        $payload = [
            'transport' => $transport,
            'distance_km' => $distanceKm,
            'parcel' => [
                'weight_grams' => $weightGrams,
                'dimensions' => ['length' => 30, 'width' => 20, 'height' => 10],
            ],
        ];

        if (null !== $kind) {
            $payload['light_vehicle_kind'] = $kind;
        }

        return $payload;
    }

    /**
     * @return array<string, int>
     */
    private function rowCounts(): array
    {
        $connection = $this->connection();

        return [
            'users' => (int) $connection->fetchOne('SELECT count(*) FROM users'),
            'sender_profiles' => (int) $connection->fetchOne('SELECT count(*) FROM sender_profiles'),
        ];
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }

    private function intParam(string $name): int
    {
        return (int) self::getContainer()->getParameter($name);
    }

    private function floatParam(string $name): float
    {
        return (float) self::getContainer()->getParameter($name);
    }
}
