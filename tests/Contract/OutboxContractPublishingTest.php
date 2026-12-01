<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\Identity\Role;
use App\Infrastructure\Notifications\OutboxPublisher;
use App\Infrastructure\Notifications\Schema\EventSchemaValidator;
use App\Tests\Support\Dispatch\DispatchScenarioTrait;
use App\Tests\Support\IdentityScenarioTrait;
use App\Tests\Support\Order\OrderApiTrait;
use App\Tests\Support\Order\OrderScenarioTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Контрактный уровень на живом сценарии.
 *
 * Заказ создаётся через API, курьер назначается и проводит его по этапам; затем настоящий
 * публикатор журнала проверяет строки `outbox_messages` по схемам v1 и отмечает их отправленными.
 * Проверяются именно те строки, которые увидит сервис оповещений: идентификаторы числовые.
 */
final class OutboxContractPublishingTest extends WebTestCase
{
    use DispatchScenarioTrait;
    use IdentityScenarioTrait;
    use OrderApiTrait;
    use OrderScenarioTrait;

    private const string SCHEMA_DIRECTORY = __DIR__.'/../../contracts/notifications';

    #[Test]
    public function publishedOrderEventsMatchV1Contracts(): void
    {
        $client = static::createClient();
        $this->zone('center');

        $senderToken = $this->tokenFor($client, 'contract-sender@example.com');
        $order = $this->createOrderViaApi($client, $senderToken);
        $orderId = (string) $order['id'];

        $courierId = $this->courierWithProfile('contract-courier@example.com');
        $this->openShift($courierId, 'center');
        $this->moveCourier($courierId, 55.7560, 37.6175);

        $dispatcher = $this->tokenFor($client, 'contract-dispatcher@example.com', Role::Dispatcher);
        $client->request(
            'POST',
            '/api/v1/orders/'.$orderId.'/assign',
            server: $this->authHeaders($dispatcher),
            content: '{}',
        );
        self::assertResponseStatusCodeSame(200);

        $connection = $this->dispatchEntityManager()->getConnection();
        $assignmentId = (string) $connection->fetchOne(
            'SELECT id FROM assignments WHERE order_id = :order',
            ['order' => $orderId],
        );

        $courierToken = $this->login($client, 'contract-courier@example.com');

        foreach (['accept', 'pickup', 'deliver'] as $action) {
            $client->request(
                'POST',
                '/api/v1/assignments/'.$assignmentId.'/'.$action,
                server: $this->authHeaders($courierToken),
                content: '{}',
            );
            self::assertResponseStatusCodeSame(200);
        }

        // Публикатор журнала — тот же сервис, что проверяет контракт перед отправкой.
        $publisher = self::getContainer()->get('app.test.outbox_publisher');
        self::assertInstanceOf(OutboxPublisher::class, $publisher);
        self::assertSame(4, $publisher->publishBatch(), 'Создание, назначение, забор и вручение уходят в шину.');

        $orderRow = $connection->fetchAssociative(
            'SELECT o.tracking_code, o.notifier_id AS order_notifier_id, u.notifier_id AS sender_notifier_id
             FROM orders o
             JOIN users u ON u.id = o.sender_id
             WHERE o.id = :id',
            ['id' => $orderId],
        );
        self::assertIsArray($orderRow);

        $rows = $connection->fetchAllAssociative(
            "SELECT id, event_type, event_version, payload, last_error, published_at
             FROM outbox_messages
             WHERE event_type LIKE 'order.%'
             ORDER BY occurred_at",
        );
        self::assertCount(4, $rows);

        $validator = new EventSchemaValidator(self::SCHEMA_DIRECTORY);
        $types = [];

        foreach ($rows as $row) {
            $type = (string) $row['event_type'];
            $types[] = $type;

            self::assertSame(1, (int) $row['event_version'], 'Версия контракта в журнале — 1.');
            self::assertNull($row['last_error'], 'Контракт принят, ошибки нет.');
            self::assertNotNull($row['published_at'], 'Строка отмечена опубликованной.');

            /** @var array<string, mixed> $envelope */
            $envelope = json_decode((string) $row['payload'], true, flags: \JSON_THROW_ON_ERROR);

            self::assertSame('v1', $envelope['schema_version']);
            self::assertSame('events.orders', $envelope['stream']);
            self::assertSame((int) $orderRow['order_notifier_id'], $envelope['aggregate_id'], 'Агрегат — числовой псевдоидентификатор заказа.');
            self::assertNull($validator->check($type, $envelope), 'Строка журнала проходит схему v1.');

            /** @var array<string, mixed> $payload */
            $payload = $envelope['payload'];

            self::assertSame((string) $row['id'], $payload['event_id']);
            self::assertSame((int) $orderRow['order_notifier_id'], $payload['order_id']);
            self::assertSame((string) $orderRow['tracking_code'], $payload['tracking_code']);
            self::assertSame((int) $orderRow['sender_notifier_id'], $payload['sender_id']);
            self::assertSame('ru', $payload['locale']);
        }

        self::assertSame(
            ['order.created', 'order.assigned', 'order.picked_up', 'order.delivered'],
            $types,
        );
    }
}
