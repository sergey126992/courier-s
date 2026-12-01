<?php

declare(strict_types=1);

namespace App\Tests\Functional\Tracking;

use App\Tests\Support\Dispatch\DispatchScenarioTrait;
use App\Tests\Support\IdentityScenarioTrait;
use App\Tests\Support\Order\OrderApiTrait;
use App\Tests\Support\Order\OrderScenarioTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Геоточки и heartbeat (FR-TRK-101…114, ЧТЗ 8.4).
 */
final class TrackingPointsTest extends WebTestCase
{
    use DispatchScenarioTrait;
    use IdentityScenarioTrait;
    use OrderApiTrait;
    use OrderScenarioTrait;

    #[Test]
    public function itAcceptsPointForAcceptedAssignment(): void
    {
        $client = static::createClient();
        [$token, $courierId, $assignmentId] = $this->prepareAssignment($client, 'points-accept@example.com');

        $this->postPoint($client, $assignmentId, $token, ['latitude' => 55.7601, 'longitude' => 37.6184]);

        self::assertResponseStatusCodeSame(202);
        $body = $this->decode($client);
        self::assertTrue($body['data']['accepted']);
        self::assertIsString($body['data']['recorded_at']);
        self::assertSame(1, $this->trackingPointCount($assignmentId));
        self::assertSame(1, $this->courierPositionCount($courierId));
    }

    #[Test]
    public function itRejectsPointOutOfSequence(): void
    {
        $client = static::createClient();
        [$token, , $assignmentId] = $this->prepareAssignment($client, 'points-order@example.com');

        $this->postPoint($client, $assignmentId, $token, [
            'latitude' => 55.7601,
            'longitude' => 37.6184,
            'recorded_at' => (new \DateTimeImmutable('-5 minutes'))->format(\DATE_ATOM),
        ]);
        self::assertResponseStatusCodeSame(202);

        $this->postPoint($client, $assignmentId, $token, [
            'latitude' => 55.7602,
            'longitude' => 37.6185,
            'recorded_at' => (new \DateTimeImmutable('-6 minutes'))->format(\DATE_ATOM),
        ]);

        self::assertResponseStatusCodeSame(422);
        $body = $this->decode($client);
        self::assertSame('TRACKING_POINT_OUT_OF_SEQUENCE', $body['code']);
        self::assertSame('recorded_at', $body['errors'][0]['field']);
        self::assertSame(1, $this->trackingPointCount($assignmentId));
    }

    #[Test]
    public function itRejectsPointFromFuture(): void
    {
        $client = static::createClient();
        [$token, , $assignmentId] = $this->prepareAssignment($client, 'points-future@example.com');

        $this->postPoint($client, $assignmentId, $token, [
            'latitude' => 55.7601,
            'longitude' => 37.6184,
            'recorded_at' => (new \DateTimeImmutable('+2 hours'))->format(\DATE_ATOM),
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('TRACKING_POINT_IN_FUTURE', $this->decode($client)['code']);
        self::assertSame(0, $this->trackingPointCount($assignmentId));
    }

    #[Test]
    public function itRejectsPointForAssignmentThatIsNotActive(): void
    {
        $client = static::createClient();
        [$token, , $assignmentId] = $this->prepareAssignment($client, 'points-inactive@example.com', 'assigned');

        $this->postPoint($client, $assignmentId, $token, ['latitude' => 55.7601, 'longitude' => 37.6184]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('ASSIGNMENT_NOT_ACTIVE', $this->decode($client)['code']);
        self::assertSame(0, $this->trackingPointCount($assignmentId));
    }

    #[Test]
    public function itHidesForeignAssignmentBehindNotFound(): void
    {
        $client = static::createClient();
        [$ownerToken, $courierIdA, $assignmentId] = $this->prepareAssignment($client, 'points-owner@example.com');
        self::assertNotSame('', $ownerToken);
        $this->courierWithProfile('points-stranger@example.com');
        $strangerToken = $this->login($client, 'points-stranger@example.com');

        $this->postPoint($client, $assignmentId, $strangerToken, ['latitude' => 55.7601, 'longitude' => 37.6184]);

        self::assertResponseStatusCodeSame(404);
        self::assertSame('ASSIGNMENT_NOT_FOUND', $this->decode($client)['code']);

        // Точка курьера-владельца не появилась.
        self::assertSame(0, $this->trackingPointCount($assignmentId));
        self::assertSame(0, $this->courierPositionCount($courierIdA));
    }

    #[Test]
    public function itUpdatesCourierPositionOnHeartbeatWithoutWritingHistory(): void
    {
        $client = static::createClient();
        [$token, $courierId, $assignmentId] = $this->prepareAssignment($client, 'points-heartbeat@example.com');

        $this->postLocation($client, $token, ['latitude' => 55.7701, 'longitude' => 37.6284]);

        self::assertResponseStatusCodeSame(202);
        self::assertSame(1, $this->courierPositionCount($courierId));
        self::assertSame(0, $this->trackingPointCount($assignmentId));

        // Второй heartbeat заменяет позицию, а не добавляет строку.
        $this->postLocation($client, $token, ['latitude' => 55.7702, 'longitude' => 37.6285]);
        self::assertResponseStatusCodeSame(202);
        self::assertSame(1, $this->courierPositionCount($courierId));
    }

    #[Test]
    public function itRejectsHeartbeatWithoutOpenShift(): void
    {
        $client = static::createClient();
        $this->courierWithProfile('points-no-shift@example.com');
        $token = $this->login($client, 'points-no-shift@example.com');

        $this->postLocation($client, $token, ['latitude' => 55.7701, 'longitude' => 37.6284]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('COURIER_SHIFT_NOT_OPEN', $this->decode($client)['code']);
    }

    #[Test]
    public function itRejectsDispatcherOnPointEndpoints(): void
    {
        $client = static::createClient();
        [, , $assignmentId] = $this->prepareAssignment($client, 'points-dispatcher@example.com');
        $dispatcherToken = $this->tokenFor($client, 'points-dispatcher-user@example.com', \App\Domain\Identity\Role::Dispatcher);

        $this->postPoint($client, $assignmentId, $dispatcherToken, ['latitude' => 55.7601, 'longitude' => 37.6184]);
        self::assertResponseStatusCodeSame(404);

        $this->postLocation($client, $dispatcherToken, ['latitude' => 55.7601, 'longitude' => 37.6184]);
        self::assertResponseStatusCodeSame(403);
    }

    #[Test]
    public function itRejectsCoordinatesOutsideRanges(): void
    {
        $client = static::createClient();
        [$token, , $assignmentId] = $this->prepareAssignment($client, 'points-bad-coords@example.com');

        $this->postPoint($client, $assignmentId, $token, ['latitude' => 95.0, 'longitude' => 37.6184]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('VALIDATION_FAILED', $this->decode($client)['code']);
    }

    /**
     * @return array{KernelBrowser, string, string, string, string}
     */
    /**
     * @return array{KernelBrowser, string, string, string, string}
     */
    private function prepareAssignment(KernelBrowser $client, string $email, string $status = 'accepted'): array
    {
        $this->zone('center');
        $senderToken = $this->tokenFor($client, 'sender-'.$email);
        $order = $this->createOrderViaApi($client, $senderToken);

        $courierId = $this->courierWithProfile($email);
        $this->openShift($courierId, 'center');
        $assignmentId = $this->insertAssignmentRecord((string) $order['id'], $courierId, $status);
        $token = $this->login($client, $email);

        return [$token, $courierId, $assignmentId, (string) $order['id']];
    }

    private function insertAssignmentRecord(string $orderId, string $courierId, string $status): string
    {
        $this->activeAssignment($orderId, $courierId, $status);

        $id = $this->dispatchEntityManager()->getConnection()->fetchOne(
            'SELECT id FROM assignments WHERE order_id = :order AND courier_id = :courier',
            ['order' => $orderId, 'courier' => $courierId],
        );

        return (string) $id;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function postPoint(KernelBrowser $client, string $assignmentId, string $token, array $payload): void
    {
        $client->request(
            'POST',
            '/api/v1/assignments/'.$assignmentId.'/points',
            server: $this->authHeaders($token),
            content: json_encode($payload, \JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function postLocation(KernelBrowser $client, string $token, array $payload): void
    {
        $client->request(
            'POST',
            '/api/v1/courier/location',
            server: $this->authHeaders($token),
            content: json_encode($payload, \JSON_THROW_ON_ERROR),
        );
    }

    private function trackingPointCount(string $assignmentId): int
    {
        return (int) $this->dispatchEntityManager()->getConnection()->fetchOne(
            'SELECT count(*) FROM tracking_points WHERE assignment_id = :id',
            ['id' => $assignmentId],
        );
    }

    private function courierPositionCount(string $courierId): int
    {
        return (int) $this->dispatchEntityManager()->getConnection()->fetchOne(
            'SELECT count(*) FROM courier_last_positions WHERE courier_id = :id',
            ['id' => $courierId],
        );
    }
}
