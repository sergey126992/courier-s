<?php

declare(strict_types=1);

namespace App\Tests\Functional\Dispatch;

use App\Tests\Support\Dispatch\DispatchScenarioTrait;
use App\Tests\Support\IdentityScenarioTrait;
use App\Tests\Support\Order\OrderApiTrait;
use App\Tests\Support\Order\OrderScenarioTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Смены курьера через API (FR-DSP-101…106, ЧТЗ 8.1).
 *
 * Проверяется сценарий целиком: открытие, текущая смена, закрытие и все
 * отказы — повторное открытие, пересечение, активный заказ, чужая смена.
 */
final class CourierShiftTest extends WebTestCase
{
    use DispatchScenarioTrait;
    use IdentityScenarioTrait;
    use OrderApiTrait;
    use OrderScenarioTrait;

    #[Test]
    public function itOpensCurrentAndClosesShift(): void
    {
        $client = static::createClient();
        $courierId = $this->courierWithProfile('shift-open@example.com');
        $token = $this->login($client, 'shift-open@example.com');

        $this->postShift($client, $token, ['started_at' => $this->minutesAgo(60)]);
        self::assertResponseStatusCodeSame(201);

        $data = $this->decode($client)['data'];
        self::assertIsArray($data);
        self::assertSame('open', $data['status']);
        self::assertSame($courierId, $data['courier_id']);
        self::assertNull($data['ended_at']);

        $shiftId = (string) $data['id'];
        self::assertSame('/api/v1/courier/shifts/'.$shiftId, $client->getResponse()->headers->get('Location'));

        $client->request('GET', '/api/v1/courier/shifts/current', server: $this->authHeaders($token));
        self::assertResponseStatusCodeSame(200);
        self::assertSame($shiftId, $this->decode($client)['data']['id']);

        $client->request('POST', '/api/v1/courier/shifts/'.$shiftId.'/close', server: $this->authHeaders($token));
        self::assertResponseStatusCodeSame(200);
        self::assertSame('closed', $this->decode($client)['data']['status']);

        $client->request('POST', '/api/v1/courier/shifts/'.$shiftId.'/close', server: $this->authHeaders($token));
        self::assertResponseStatusCodeSame(409);
        self::assertSame('COURIER_SHIFT_NOT_OPEN', $this->decode($client)['code']);
    }

    #[Test]
    public function itOpensShiftWithZone(): void
    {
        $client = static::createClient();
        $this->zone('center');
        $this->courierWithProfile('shift-zone@example.com');
        $token = $this->login($client, 'shift-zone@example.com');

        $this->postShift($client, $token, ['zone' => 'center', 'started_at' => $this->minutesAgo(30)]);

        self::assertResponseStatusCodeSame(201);
        self::assertSame('center', $this->decode($client)['data']['zone']);
    }

    #[Test]
    public function itRejectsSecondShiftWhileFirstIsOpen(): void
    {
        $client = static::createClient();
        $this->courierWithProfile('shift-twice@example.com');
        $token = $this->login($client, 'shift-twice@example.com');

        $this->postShift($client, $token, ['started_at' => $this->minutesAgo(60)]);
        self::assertResponseStatusCodeSame(201);

        $this->postShift($client, $token, ['started_at' => $this->minutesAgo(30)]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('COURIER_SHIFT_ALREADY_OPEN', $this->decode($client)['code']);
    }

    #[Test]
    public function itRejectsOverlappingPeriod(): void
    {
        $client = static::createClient();
        $courierId = $this->courierWithProfile('shift-overlap@example.com');
        $token = $this->login($client, 'shift-overlap@example.com');
        $this->closedShift($courierId, new \DateTimeImmutable('-3 hours'), new \DateTimeImmutable('-2 hours'));

        $this->postShift($client, $token, ['started_at' => $this->minutesAgo(150)]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('COURIER_SHIFT_OVERLAP', $this->decode($client)['code']);
    }

    #[Test]
    public function itRejectsShiftStartingInTheFuture(): void
    {
        $client = static::createClient();
        $this->courierWithProfile('shift-future@example.com');
        $token = $this->login($client, 'shift-future@example.com');

        $this->postShift($client, $token, ['started_at' => (new \DateTimeImmutable('+10 minutes'))->format(\DATE_ATOM)]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('INVALID_SHIFT_PERIOD', $this->decode($client)['code']);
    }

    #[Test]
    public function itRejectsInactiveCourier(): void
    {
        $client = static::createClient();
        $this->courierWithProfile('shift-inactive@example.com', isActive: false);
        $token = $this->login($client, 'shift-inactive@example.com');

        $this->postShift($client, $token, ['started_at' => $this->minutesAgo(60)]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('COURIER_INACTIVE', $this->decode($client)['code']);
    }

    #[Test]
    public function itRejectsCourierWithoutProfile(): void
    {
        $client = static::createClient();
        $this->createUserWithRole('shift-no-profile@example.com', \App\Domain\Identity\Role::Courier);
        $token = $this->login($client, 'shift-no-profile@example.com');

        $this->postShift($client, $token, ['started_at' => $this->minutesAgo(60)]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('FORBIDDEN', $this->decode($client)['code']);
    }

    #[Test]
    public function itRejectsSenderOnShiftEndpoints(): void
    {
        $client = static::createClient();
        $token = $this->tokenFor($client, 'shift-sender@example.com');

        $this->postShift($client, $token, []);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('ACCESS_DENIED', $this->decode($client)['code']);
    }

    #[Test]
    public function itRejectsGuestOnShiftEndpoints(): void
    {
        $client = static::createClient();

        $this->postShift($client, null, []);

        self::assertResponseStatusCodeSame(401);
    }

    #[Test]
    public function itHidesForeignShiftBehindNotFound(): void
    {
        $client = static::createClient();
        $ownerId = $this->courierWithProfile('shift-owner@example.com');
        $ownerToken = $this->login($client, 'shift-owner@example.com');
        $this->postShift($client, $ownerToken, ['started_at' => $this->minutesAgo(60)]);
        $shiftId = (string) ($this->decode($client)['data']['id'] ?? '');

        $this->courierWithProfile('shift-stranger@example.com');
        $strangerToken = $this->login($client, 'shift-stranger@example.com');
        $client->request('POST', '/api/v1/courier/shifts/'.$shiftId.'/close', server: $this->authHeaders($strangerToken));

        self::assertResponseStatusCodeSame(404);
        self::assertSame('SHIFT_NOT_FOUND', $this->decode($client)['code']);

        // Открытая смена владельца не тронута.
        $client->request('GET', '/api/v1/courier/shifts/current', server: $this->authHeaders($ownerToken));
        self::assertResponseStatusCodeSame(200);
        self::assertSame($ownerId, $this->decode($client)['data']['courier_id']);
    }

    #[Test]
    public function itRejectsClosingShiftWithActiveAssignment(): void
    {
        $client = static::createClient();
        $this->zone('center');
        $senderToken = $this->tokenFor($client, 'shift-sender-order@example.com');
        $order = $this->createOrderViaApi($client, $senderToken);

        $courierId = $this->courierWithProfile('shift-busy@example.com');
        $shiftId = $this->openShift($courierId, 'center');
        $this->activeAssignment((string) $order['id'], $courierId);

        $token = $this->login($client, 'shift-busy@example.com');
        $client->request('POST', '/api/v1/courier/shifts/'.$shiftId.'/close', server: $this->authHeaders($token));

        self::assertResponseStatusCodeSame(409);
        self::assertSame('SHIFT_HAS_ACTIVE_ASSIGNMENT', $this->decode($client)['code']);
    }

    #[Test]
    public function itReturnsNotFoundForCurrentShiftWhenNoneIsOpen(): void
    {
        $client = static::createClient();
        $this->courierWithProfile('shift-none@example.com');
        $token = $this->login($client, 'shift-none@example.com');

        $client->request('GET', '/api/v1/courier/shifts/current', server: $this->authHeaders($token));

        self::assertResponseStatusCodeSame(404);
        self::assertSame('SHIFT_NOT_FOUND', $this->decode($client)['code']);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function postShift(KernelBrowser $client, ?string $token, array $payload): void
    {
        $client->request(
            'POST',
            '/api/v1/courier/shifts',
            server: $this->authHeaders($token),
            content: json_encode([] === $payload ? new \stdClass() : $payload, \JSON_THROW_ON_ERROR),
        );
    }

    private function minutesAgo(int $minutes): string
    {
        return (new \DateTimeImmutable(sprintf('-%d minutes', $minutes)))->format(\DATE_ATOM);
    }
}
