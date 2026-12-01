<?php

declare(strict_types=1);

namespace App\Tests\Functional\Order;

use App\Application\Order\Port\OrderStatusTransitions;
use App\Domain\Identity\Role;
use App\Domain\Order\OrderStatus;
use App\Domain\Order\TransitionAuthor;
use App\Tests\Support\IdentityScenarioTrait;
use App\Tests\Support\Order\OrderApiTrait;
use App\Tests\Support\Order\OrderScenarioTrait;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Отмена заказа (FR-ORD-124, FR-ORD-128, FR-ORD-129, FR-ORD-135).
 *
 * Отправитель отменяет свой заказ до забора, диспетчер — любой; чужие
 * и несуществующие заказы неотличимы, после забора — конфликт состояния.
 */
final class CancelOrderTest extends WebTestCase
{
    use IdentityScenarioTrait;
    use OrderApiTrait;
    use OrderScenarioTrait;

    #[Test]
    public function itCancelsOwnOrderAndRecordsAuthor(): void
    {
        $client = static::createClient();
        $this->zone();
        $token = $this->tokenFor($client, 'cancel@example.com');
        $order = $this->createOrderViaApi($client, $token);

        $this->cancelOrder($client, $token, (string) $order['id']);

        self::assertResponseStatusCodeSame(200);
        $body = $this->decode($client);
        self::assertSame('cancelled', $body['data']['status']);
        self::assertNotNull($body['data']['cancelled_at']);

        $row = $this->connection()->fetchAssociative(
            "SELECT from_status, to_status, author_id FROM order_status_history WHERE to_status = 'cancelled' LIMIT 1",
        );

        self::assertIsArray($row);
        self::assertSame('created', $row['from_status']);
        self::assertSame('cancelled', $row['to_status']);
        self::assertSame(
            $this->connection()->fetchOne('SELECT id FROM users WHERE email = :email', ['email' => 'cancel@example.com']),
            $row['author_id'],
        );
    }

    #[Test]
    public function itLetsDispatcherCancelAnyOrder(): void
    {
        $client = static::createClient();
        $this->zone();
        $senderToken = $this->tokenFor($client, 'sender-own@example.com');
        $order = $this->createOrderViaApi($client, $senderToken);

        $dispatcherToken = $this->tokenFor($client, 'dispatcher-cancel@example.com', Role::Dispatcher);
        $this->cancelOrder($client, $dispatcherToken, (string) $order['id']);

        self::assertResponseStatusCodeSame(200);
        self::assertSame('cancelled', $this->decode($client)['data']['status']);

        $row = $this->connection()->fetchAssociative(
            "SELECT author_id FROM order_status_history WHERE to_status = 'cancelled' LIMIT 1",
        );
        self::assertIsArray($row);
        self::assertSame(
            $this->connection()->fetchOne('SELECT id FROM users WHERE email = :email', ['email' => 'dispatcher-cancel@example.com']),
            $row['author_id'],
        );
    }

    #[Test]
    public function itHidesForeignOrderAsNotFound(): void
    {
        $client = static::createClient();
        $this->zone();
        $ownerToken = $this->tokenFor($client, 'owner@example.com');
        $order = $this->createOrderViaApi($client, $ownerToken);

        $strangerToken = $this->tokenFor($client, 'stranger@example.com');
        $this->cancelOrder($client, $strangerToken, (string) $order['id']);

        self::assertResponseStatusCodeSame(404);
        $foreign = $this->decode($client);

        $this->cancelOrder($client, $strangerToken, '01a20000-0000-7000-8000-000000000000');
        self::assertResponseStatusCodeSame(404);
        $missing = $this->decode($client);

        self::assertSame($missing['code'], $foreign['code'], 'Чужой заказ неотличим от несуществующего.');
        self::assertSame($missing['detail'], $foreign['detail']);
        self::assertSame(404, $foreign['status']);
    }

    #[Test]
    public function itRejectsCancellationAfterPickup(): void
    {
        $client = static::createClient();
        $this->zone();
        $token = $this->tokenFor($client, 'after-pickup@example.com');
        $order = $this->createOrderViaApi($client, $token);
        $courierId = $this->createUserWithRole('courier-pickup@example.com', Role::Courier);

        /** @var OrderStatusTransitions $transitions */
        $transitions = self::getContainer()->get('app.test.order_status_transitions');
        $author = new TransitionAuthor($courierId, Role::Courier);

        // Диспетчер назначает и курьер двигает заказ до забора посылки.
        $dispatcherId = $this->createUserWithRole('dispatcher-assign@example.com', Role::Dispatcher);
        $transitions->apply((string) $order['id'], OrderStatus::Assigned, new TransitionAuthor($dispatcherId, Role::Dispatcher));
        $transitions->apply((string) $order['id'], OrderStatus::Accepted, $author);
        $transitions->apply((string) $order['id'], OrderStatus::PickedUp, $author);

        $this->cancelOrder($client, $token, (string) $order['id']);

        self::assertResponseStatusCodeSame(409);
        $body = $this->decode($client);
        self::assertSame('ORDER_STATUS_TRANSITION_NOT_ALLOWED', $body['code']);
        self::assertSame('picked_up', $body['errors'][0]['current_status']);
    }

    #[Test]
    public function itForbidsCourierToCancel(): void
    {
        $client = static::createClient();
        $this->zone();
        $senderToken = $this->tokenFor($client, 'sender-courier@example.com');
        $order = $this->createOrderViaApi($client, $senderToken);

        $courierToken = $this->tokenFor($client, 'courier-cancel@example.com', Role::Courier);
        $this->cancelOrder($client, $courierToken, (string) $order['id']);

        self::assertResponseStatusCodeSame(404);
    }

    #[Test]
    public function itRequiresToken(): void
    {
        $client = static::createClient();

        $client->request('POST', '/api/v1/orders/01a20000-0000-7000-8000-000000000000/cancel');

        self::assertResponseStatusCodeSame(401);
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
