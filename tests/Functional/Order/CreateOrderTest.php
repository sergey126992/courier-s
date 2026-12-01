<?php

declare(strict_types=1);

namespace App\Tests\Functional\Order;

use App\Application\Order\Port\IdempotencyStorage;
use App\Domain\Identity\Role;
use App\Tests\Support\IdentityScenarioTrait;
use App\Tests\Support\Order\OrderApiTrait;
use App\Tests\Support\Order\OrderScenarioTrait;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Создание заказа через API (ЧТЗ 8.2, сценарии 3–8, 18).
 *
 * Проверяется контракт ответа, фиксация цены, идемпотентность и коды ошибок.
 */
final class CreateOrderTest extends WebTestCase
{
    use IdentityScenarioTrait;
    use OrderApiTrait;
    use OrderScenarioTrait;

    #[Test]
    public function itCreatesOrderWithFixedPriceAndHistory(): void
    {
        $client = static::createClient();
        $this->zone();
        $token = $this->tokenFor($client, 'create@example.com');

        $this->postOrder($client, $token, $this->orderPayload(), $this->idempotencyKey());

        self::assertResponseStatusCodeSame(201);
        self::assertResponseHeaderSame('Content-Type', 'application/json');

        $body = $this->decode($client);
        self::assertArrayHasKey('data', $body);
        $data = $body['data'];

        self::assertMatchesRegularExpression('/^CRG-\d{4}-\d{6}$/', (string) $data['number']);
        self::assertMatchesRegularExpression('/^trk_[a-z0-9]+$/', (string) $data['tracking_code']);
        self::assertSame('created', $data['status']);
        self::assertSame('on_foot', $data['transport']);
        self::assertNull($data['light_vehicle_kind']);
        self::assertGreaterThan(0, $data['distance_km']);
        self::assertGreaterThan(0, $data['eta_minutes']);
        self::assertSame('RUB', $data['price']['currency']);
        self::assertIsInt($data['price']['amount']);

        $sum = 0;

        foreach ($data['breakdown'] as $line) {
            self::assertIsInt($line['amount'], 'Сумма строки разбивки — целые минорные единицы.');
            $sum += $line['amount'];
        }

        self::assertSame($data['price']['amount'], $sum);
        self::assertSame('Тверской', $data['pickup']['district']);
        self::assertSame('Арбат', $data['dropoff']['district']);
        self::assertMatchesRegularExpression('/\+03:00$/', (string) $data['created_at']);

        self::assertResponseHeaderSame('Location', '/api/v1/orders/'.$data['id']);

        $connection = $this->connection();
        self::assertSame(1, (int) $connection->fetchOne('SELECT count(*) FROM orders'));
        self::assertSame(1, (int) $connection->fetchOne('SELECT count(*) FROM order_status_history'));

        $history = $connection->fetchAssociative('SELECT from_status, to_status FROM order_status_history');
        self::assertIsArray($history);
        self::assertNull($history['from_status']);
        self::assertSame('created', $history['to_status']);
    }

    #[Test]
    public function itReplaysResponseForSameKeyAndBody(): void
    {
        $client = static::createClient();
        $this->zone();
        $token = $this->tokenFor($client, 'replay@example.com');
        $key = $this->idempotencyKey();
        $payload = $this->orderPayload();

        $this->postOrder($client, $token, $payload, $key);
        self::assertResponseStatusCodeSame(201);
        $first = (string) $client->getResponse()->getContent();
        $firstStatus = $client->getResponse()->getStatusCode();

        $this->postOrder($client, $token, $payload, $key);

        self::assertSame($firstStatus, $client->getResponse()->getStatusCode());
        self::assertSame($first, (string) $client->getResponse()->getContent());
        self::assertSame(1, (int) $this->connection()->fetchOne('SELECT count(*) FROM orders'));
    }

    #[Test]
    public function itRejectsSameKeyWithDifferentBody(): void
    {
        $client = static::createClient();
        $this->zone();
        $token = $this->tokenFor($client, 'conflict@example.com');
        $key = $this->idempotencyKey();

        $this->postOrder($client, $token, $this->orderPayload(), $key);
        self::assertResponseStatusCodeSame(201);

        $this->postOrder($client, $token, $this->orderPayload(['parcel' => ['weight_grams' => 1200]]), $key);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('IDEMPOTENCY_KEY_CONFLICT', $this->decode($client)['code']);
        self::assertSame(1, (int) $this->connection()->fetchOne('SELECT count(*) FROM orders'));
    }

    #[Test]
    public function itRejectsRequestWithoutKey(): void
    {
        $client = static::createClient();
        $this->zone();
        $token = $this->tokenFor($client, 'no-key@example.com');

        $this->postOrder($client, $token, $this->orderPayload(), null);

        self::assertResponseStatusCodeSame(422);
        $body = $this->decode($client);
        self::assertSame('VALIDATION_FAILED', $body['code']);
        self::assertSame('header.Idempotency-Key', $body['errors'][0]['field']);
        self::assertSame(0, (int) $this->connection()->fetchOne('SELECT count(*) FROM orders'));
    }

    #[Test]
    public function itRejectsTooShortKey(): void
    {
        $client = static::createClient();
        $this->zone();
        $token = $this->tokenFor($client, 'short-key@example.com');

        $this->postOrder($client, $token, $this->orderPayload(), 'short');

        self::assertResponseStatusCodeSame(422);
        self::assertSame('VALIDATION_FAILED', $this->decode($client)['code']);
    }

    #[Test]
    public function itRejectsRepeatedRequestInProgress(): void
    {
        $client = static::createClient();
        $this->zone();
        $token = $this->tokenFor($client, 'in-progress@example.com');
        $key = $this->idempotencyKey();

        /** @var IdempotencyStorage $storage */
        $storage = self::getContainer()->get('app.test.idempotency_storage');
        $userId = $this->connection()->fetchOne('SELECT id FROM users WHERE email = :email', ['email' => 'in-progress@example.com']);
        $storage->begin((string) $userId, $key, 'another-hash');

        $this->postOrder($client, $token, $this->orderPayload(), $key);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('IDEMPOTENCY_KEY_IN_PROGRESS', $this->decode($client)['code']);
        self::assertSame(0, (int) $this->connection()->fetchOne('SELECT count(*) FROM orders'));
    }

    #[Test]
    public function itScopesKeyByUser(): void
    {
        $client = static::createClient();
        $this->zone();
        $first = $this->tokenFor($client, 'first@example.com');
        $second = $this->tokenFor($client, 'second@example.com');
        $key = $this->idempotencyKey();

        $this->postOrder($client, $first, $this->orderPayload(), $key);
        self::assertResponseStatusCodeSame(201);

        $this->postOrder($client, $second, $this->orderPayload(), $key);
        self::assertResponseStatusCodeSame(201);

        self::assertSame(2, (int) $this->connection()->fetchOne('SELECT count(*) FROM orders'));
    }

    #[Test]
    public function itRejectsAddressOutsideServiceArea(): void
    {
        $client = static::createClient();
        $this->zone();
        $token = $this->tokenFor($client, 'outside@example.com');

        $this->postOrder($client, $token, $this->orderPayload([
            'pickup' => ['latitude' => 55.9500, 'longitude' => 37.6173],
        ]), $this->idempotencyKey());

        self::assertResponseStatusCodeSame(422);
        self::assertSame('ADDRESS_OUTSIDE_SERVICE_AREA', $this->decode($client)['code']);
    }

    #[Test]
    public function itRejectsParcelOverTransportLimit(): void
    {
        $client = static::createClient();
        $this->zone();
        $token = $this->tokenFor($client, 'heavy@example.com');

        $this->postOrder($client, $token, $this->orderPayload([
            'parcel' => ['weight_grams' => 5400],
        ]), $this->idempotencyKey());

        self::assertResponseStatusCodeSame(422);
        $body = $this->decode($client);
        self::assertSame('PARCEL_TOO_HEAVY_FOR_TRANSPORT', $body['code']);
        self::assertSame('parcel.weight_grams', $body['errors'][0]['field']);
    }

    #[Test]
    public function itRejectsDistanceOverTransportRadius(): void
    {
        $client = static::createClient();
        $this->zone();
        $token = $this->tokenFor($client, 'far@example.com');

        $this->postOrder($client, $token, $this->orderPayload([
            'dropoff' => ['latitude' => 55.8000, 'longitude' => 37.7000],
        ]), $this->idempotencyKey());

        self::assertResponseStatusCodeSame(422);
        self::assertSame('PARCEL_OUTSIDE_DELIVERY_RADIUS', $this->decode($client)['code']);
    }

    #[Test]
    public function itRejectsRequestedAtInPast(): void
    {
        $client = static::createClient();
        $this->zone();
        $token = $this->tokenFor($client, 'past@example.com');

        $this->postOrder($client, $token, $this->orderPayload([
            'requested_at' => '2020-01-01T10:00:00+03:00',
        ]), $this->idempotencyKey());

        self::assertResponseStatusCodeSame(422);
        $body = $this->decode($client);
        self::assertSame('REQUESTED_AT_IN_PAST', $body['code']);
        self::assertSame('requested_at', $body['errors'][0]['field']);
    }

    #[Test]
    public function itRejectsZoneInRequestBody(): void
    {
        $client = static::createClient();
        $this->zone();
        $token = $this->tokenFor($client, 'zone-field@example.com');

        $this->postOrder($client, $token, $this->orderPayload(['zone' => 'center']), $this->idempotencyKey());

        self::assertResponseStatusCodeSame(422);
        self::assertSame('VALIDATION_FAILED', $this->decode($client)['code']);
    }

    #[Test]
    public function itRejectsFlatParcelFieldsAtRoot(): void
    {
        $client = static::createClient();
        $this->zone();
        $token = $this->tokenFor($client, 'flat@example.com');

        $this->postOrder($client, $token, $this->orderPayload(['weight_grams' => 1500]), $this->idempotencyKey());

        self::assertResponseStatusCodeSame(422);
        self::assertSame('VALIDATION_FAILED', $this->decode($client)['code']);
    }

    #[Test]
    public function itRequiresVerifiedSender(): void
    {
        $client = static::createClient();
        $this->zone();
        $this->registerUser('unverified@example.com');
        $this->requestJson($client, 'POST', '/api/v1/auth/login', ['email' => 'unverified@example.com', 'password' => 'password123']);
        self::assertResponseStatusCodeSame(403);

        // Токен неподтверждённому не выдаётся: проверим запрет через роль диспетчера.
        $token = $this->tokenFor($client, 'dispatcher@example.com', Role::Dispatcher);
        $this->postOrder($client, $token, $this->orderPayload(), $this->idempotencyKey());

        self::assertResponseStatusCodeSame(403);
        self::assertSame('ACCESS_DENIED', $this->decode($client)['code']);
    }

    #[Test]
    public function itRequiresToken(): void
    {
        $client = static::createClient();

        $this->postOrder($client, null, $this->orderPayload(), $this->idempotencyKey());

        self::assertResponseStatusCodeSame(401);
    }

    #[Test]
    public function itLimitsOrderCreation(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $this->zone();
        $token = $this->tokenFor($client, 'limit@example.com');
        $limit = (int) self::getContainer()->getParameter('courier.rate_limits.orders_create.limit');

        for ($attempt = 1; $attempt <= $limit; ++$attempt) {
            $this->postOrder($client, $token, $this->orderPayload(), $this->idempotencyKey());
            self::assertResponseStatusCodeSame(201, \sprintf('Запрос %d ещё в пределах лимита.', $attempt));
        }

        $this->postOrder($client, $token, $this->orderPayload(), $this->idempotencyKey());

        self::assertResponseStatusCodeSame(429);
        self::assertSame('RATE_LIMITED', $this->decode($client)['code']);
        self::assertTrue($client->getResponse()->headers->has('Retry-After'));
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
