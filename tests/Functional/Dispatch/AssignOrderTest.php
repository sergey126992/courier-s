<?php

declare(strict_types=1);

namespace App\Tests\Functional\Dispatch;

use App\Application\Order\Port\OrderStatusTransitions;
use App\Domain\Identity\Role;
use App\Domain\Order\OrderStatus;
use App\Domain\Order\TransitionAuthor;
use App\Infrastructure\Persistence\Doctrine\Entity\Dispatch\AssignmentRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Geography\ZoneRecord;
use App\Tests\Support\Dispatch\DispatchScenarioTrait;
use App\Tests\Support\IdentityScenarioTrait;
use App\Tests\Support\Order\OrderApiTrait;
use App\Tests\Support\Order\OrderScenarioTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Подбор и назначение курьера через API (FR-DSP-111…139, ЧТЗ 8.2).
 *
 * Проверяются и успешный путь, и все отказы: нет кандидатов, курьер без
 * смены, несовпадение транспорта, занятый курьер, права диспетчера и
 * переназначение после неудачной попытки.
 */
final class AssignOrderTest extends WebTestCase
{
    use DispatchScenarioTrait;
    use IdentityScenarioTrait;
    use OrderApiTrait;
    use OrderScenarioTrait;

    #[Test]
    public function itListsCandidatesForDispatcher(): void
    {
        $client = static::createClient();
        $dispatcherToken = $this->dispatcher($client);
        $order = $this->order($client);

        $courierId = $this->courierWithProfile('cand-near@example.com');
        $this->openShift($courierId);
        $this->moveCourier($courierId, 55.7560, 37.6175);

        $this->candidates($client, (string) $order['id'], $dispatcherToken);

        self::assertResponseStatusCodeSame(200);
        $body = $this->decode($client);
        self::assertSame('nearest', $body['strategy']);
        self::assertIsArray($body['data']);
        self::assertCount(1, $body['data']);
        self::assertSame($courierId, $body['data'][0]['courier_id']);
        self::assertSame('on_foot', $body['data'][0]['transport']);
    }

    #[Test]
    public function itDoesNotOfferCourierWithoutShiftOrWithOtherTransport(): void
    {
        $client = static::createClient();
        $dispatcherToken = $this->dispatcher($client);
        $order = $this->order($client);

        $this->courierWithProfile('cand-no-shift@example.com');
        $carCourier = $this->courierWithProfile('cand-car@example.com', 'car');
        $this->openShift($carCourier);

        $this->candidates($client, (string) $order['id'], $dispatcherToken);

        self::assertResponseStatusCodeSame(200);
        self::assertSame([], $this->decode($client)['data']);
    }

    #[Test]
    public function itAssignsBestCandidateAndMovesOrderToAssigned(): void
    {
        $client = static::createClient();
        $dispatcherToken = $this->dispatcher($client);
        $order = $this->order($client);

        $courierId = $this->courierWithProfile('assign-best@example.com');
        $this->openShift($courierId);
        $this->moveCourier($courierId, 55.7560, 37.6175);

        $this->assign($client, (string) $order['id'], $dispatcherToken, []);

        self::assertResponseStatusCodeSame(200);
        $data = $this->decode($client)['data'];
        self::assertIsArray($data);
        self::assertSame($courierId, $data['courier_id']);
        self::assertSame('assigned', $data['status']);
        self::assertSame('assigned', $data['order_status']);
        self::assertSame(1, $this->assignmentCount((string) $order['id']));
    }

    #[Test]
    public function itRejectsSecondAssignmentOfSameOrder(): void
    {
        $client = static::createClient();
        $dispatcherToken = $this->dispatcher($client);
        $order = $this->order($client);

        $first = $this->courierWithProfile('assign-first@example.com');
        $this->openShift($first);
        $this->moveCourier($first, 55.7560, 37.6175);
        $second = $this->courierWithProfile('assign-second@example.com');
        $this->openShift($second);
        $this->moveCourier($second, 55.7561, 37.6176);

        $this->assign($client, (string) $order['id'], $dispatcherToken, []);
        self::assertResponseStatusCodeSame(200);

        $this->assign($client, (string) $order['id'], $dispatcherToken, []);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('ORDER_STATUS_TRANSITION_NOT_ALLOWED', $this->decode($client)['code']);
        self::assertSame(1, $this->assignmentCount((string) $order['id']));
    }

    #[Test]
    public function itRejectsAssignmentWhenNoCourierAvailable(): void
    {
        $client = static::createClient();
        $dispatcherToken = $this->dispatcher($client);
        $order = $this->order($client);

        $this->assign($client, (string) $order['id'], $dispatcherToken, []);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('NO_COURIER_AVAILABLE', $this->decode($client)['code']);
    }

    #[Test]
    public function itRejectsExplicitCourierWithoutShift(): void
    {
        $client = static::createClient();
        $dispatcherToken = $this->dispatcher($client);
        $order = $this->order($client);
        $courierId = $this->courierWithProfile('manual-no-shift@example.com');

        $this->assign($client, (string) $order['id'], $dispatcherToken, ['courier_id' => $courierId]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('COURIER_NOT_AVAILABLE', $this->decode($client)['code']);
    }

    #[Test]
    public function itRejectsExplicitCourierWithOtherTransport(): void
    {
        $client = static::createClient();
        $dispatcherToken = $this->dispatcher($client);
        $order = $this->order($client);
        $courierId = $this->courierWithProfile('manual-car@example.com', 'car');
        $this->openShift($courierId);

        $this->assign($client, (string) $order['id'], $dispatcherToken, ['courier_id' => $courierId]);

        self::assertResponseStatusCodeSame(422);
        $body = $this->decode($client);
        self::assertSame('COURIER_TRANSPORT_MISMATCH', $body['code']);
        self::assertSame('courier_id', $body['errors'][0]['field']);
        self::assertSame('on_foot', $body['errors'][0]['required_transport']);
    }

    #[Test]
    public function itRejectsExplicitCourierWithOtherZone(): void
    {
        $client = static::createClient();
        $this->zone('center');
        $this->zone('north');
        $dispatcherToken = $this->dispatcher($client);
        $order = $this->order($client);
        $courierId = $this->courierWithProfile('manual-zone@example.com');
        $this->openShift($courierId, 'north');

        $this->assign($client, (string) $order['id'], $dispatcherToken, ['courier_id' => $courierId]);

        self::assertResponseStatusCodeSame(422);
        $body = $this->decode($client);
        self::assertSame('COURIER_ZONE_MISMATCH', $body['code']);
        self::assertSame('north', $body['errors'][0]['shift_zone']);
    }

    #[Test]
    public function itRejectsBusyCourierOnSecondOrder(): void
    {
        $client = static::createClient();
        $dispatcherToken = $this->dispatcher($client);
        $firstOrder = $this->order($client);
        $secondOrder = $this->order($client);

        $courierId = $this->courierWithProfile('busy-courier@example.com');
        $this->openShift($courierId);
        $this->moveCourier($courierId, 55.7560, 37.6175);

        $this->assign($client, (string) $firstOrder['id'], $dispatcherToken, ['courier_id' => $courierId]);
        self::assertResponseStatusCodeSame(200);

        $this->assign($client, (string) $secondOrder['id'], $dispatcherToken, ['courier_id' => $courierId]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('COURIER_NOT_AVAILABLE', $this->decode($client)['code']);
        // Второго назначения не появилось: заказ без курьера.
        self::assertSame(0, $this->assignmentCount((string) $secondOrder['id']));
    }

    #[Test]
    public function itRejectsCourierAndSenderOnDispatchEndpoints(): void
    {
        $client = static::createClient();
        $senderToken = $this->tokenFor($client, 'dispatch-sender@example.com');
        $courierId = $this->courierWithProfile('dispatch-courier@example.com');
        $courierToken = $this->login($client, 'dispatch-courier@example.com');
        $this->openShift($courierId);

        $this->candidates($client, $this->anyOrderId(), $courierToken);
        self::assertResponseStatusCodeSame(403);
        self::assertSame('ACCESS_DENIED', $this->decode($client)['code']);

        $this->candidates($client, $this->anyOrderId(), $senderToken);
        self::assertResponseStatusCodeSame(403);
    }

    #[Test]
    public function itReassignsOrderAfterFailureAndKeepsPreviousAttempt(): void
    {
        $client = static::createClient();
        $dispatcherToken = $this->dispatcher($client);
        $order = $this->order($client);
        $orderId = (string) $order['id'];

        $firstCourier = $this->courierWithProfile('reassign-first@example.com');
        $this->openShift($firstCourier);
        $this->moveCourier($firstCourier, 55.7560, 37.6175);

        $this->assign($client, $orderId, $dispatcherToken, ['courier_id' => $firstCourier]);
        self::assertResponseStatusCodeSame(200);

        // Заказ проходит путь до «не выполнен»: прежняя попытка остаётся в истории.
        $this->moveOrder($orderId, OrderStatus::Accepted, Role::Courier, $firstCourier);
        $this->moveOrder($orderId, OrderStatus::PickedUp, Role::Courier, $firstCourier);
        $this->moveOrder($orderId, OrderStatus::Failed, Role::Courier, $firstCourier);

        $secondCourier = $this->courierWithProfile('reassign-second@example.com');
        $this->openShift($secondCourier);
        $this->moveCourier($secondCourier, 55.7561, 37.6176);

        $this->reassign($client, $orderId, $dispatcherToken, ['courier_id' => $secondCourier]);

        self::assertResponseStatusCodeSame(200);
        $data = $this->decode($client)['data'];
        self::assertIsArray($data);
        self::assertSame($secondCourier, $data['courier_id']);
        self::assertSame('assigned', $data['order_status']);
        self::assertSame(2, $this->assignmentCount($orderId));
    }

    #[Test]
    public function itRejectsReassignOfOrderThatIsNotFailed(): void
    {
        $client = static::createClient();
        $dispatcherToken = $this->dispatcher($client);
        $order = $this->order($client);

        $this->reassign($client, (string) $order['id'], $dispatcherToken, []);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('ORDER_STATUS_TRANSITION_NOT_ALLOWED', $this->decode($client)['code']);
    }

    #[Test]
    public function itRejectsUnknownStrategyWithValidationError(): void
    {
        $client = static::createClient();
        $dispatcherToken = $this->dispatcher($client);
        $order = $this->order($client);

        $this->assign($client, (string) $order['id'], $dispatcherToken, ['strategy' => 'unknown-rule']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('VALIDATION_FAILED', $this->decode($client)['code']);
    }

    private function dispatcher(KernelBrowser $client): string
    {
        return $this->tokenFor($client, 'assign-dispatcher@example.com', Role::Dispatcher);
    }

    /**
     * @return array<string, mixed>
     */
    private function order(KernelBrowser $client): array
    {
        // Зона одна на тест: два заказа в одном тесте не должны её дублировать.
        $zones = $this->dispatchEntityManager()->getRepository(ZoneRecord::class);

        if (null === $zones->findOneBy(['code' => 'center'])) {
            $this->zone('center');
        }

        $senderToken = $this->tokenFor($client, 'assign-sender-'.bin2hex(random_bytes(4)).'@example.com');

        return $this->createOrderViaApi($client, $senderToken);
    }

    private function anyOrderId(): string
    {
        return '01a20000-0000-7000-8000-000000000000';
    }

    private function candidates(KernelBrowser $client, string $orderId, string $token): void
    {
        $client->request('GET', '/api/v1/orders/'.$orderId.'/candidates', server: $this->authHeaders($token));
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function assign(KernelBrowser $client, string $orderId, string $token, array $payload): void
    {
        $client->request(
            'POST',
            '/api/v1/orders/'.$orderId.'/assign',
            server: $this->authHeaders($token),
            content: json_encode([] === $payload ? new \stdClass() : $payload, \JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function reassign(KernelBrowser $client, string $orderId, string $token, array $payload): void
    {
        $client->request(
            'POST',
            '/api/v1/orders/'.$orderId.'/reassign',
            server: $this->authHeaders($token),
            content: json_encode([] === $payload ? new \stdClass() : $payload, \JSON_THROW_ON_ERROR),
        );
    }

    private function moveOrder(string $orderId, OrderStatus $target, Role $role, string $actorId): void
    {
        $transitions = self::getContainer()->get('app.test.order_status_transitions');
        self::assertInstanceOf(OrderStatusTransitions::class, $transitions);
        $transitions->apply($orderId, $target, new TransitionAuthor($actorId, $role));
    }

    private function assignmentCount(string $orderId): int
    {
        /** @var EntityManagerInterface $manager */
        $manager = self::getContainer()->get(EntityManagerInterface::class);

        $records = $manager->getRepository(AssignmentRecord::class)->findBy(['order' => \Symfony\Component\Uid\Uuid::fromString($orderId)]);

        return \count($records);
    }
}
