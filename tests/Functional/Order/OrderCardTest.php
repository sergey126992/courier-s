<?php

declare(strict_types=1);

namespace App\Tests\Functional\Order;

use App\Domain\Identity\Role;
use App\Tests\Support\IdentityScenarioTrait;
use App\Tests\Support\Order\OrderApiTrait;
use App\Tests\Support\Order\OrderScenarioTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Карточка заказа через API Platform (FR-ORD-131…135, ЧТЗ 8.1).
 *
 * Права проверяет тот же Voter, что и запись: отправитель видит свой заказ,
 * диспетчер — любой. Чужой заказ неотличим от несуществующего. В ответе нет
 * служебных полей записи хранения и лишних персональных данных.
 */
final class OrderCardTest extends WebTestCase
{
    use IdentityScenarioTrait;
    use OrderApiTrait;
    use OrderScenarioTrait;

    #[Test]
    public function itReturnsOwnOrderToSenderWithoutInternalFields(): void
    {
        $client = static::createClient();
        $this->zone();
        $token = $this->tokenFor($client, 'card-owner@example.com');
        $created = $this->createOrderViaApi($client, $token);

        $card = $this->getCard($client, $token, (string) $created['id']);

        self::assertSame($created['id'], $card['id']);
        self::assertSame($created['number'], $card['number']);
        self::assertSame($created['tracking_code'], $card['trackingCode']);
        self::assertSame('created', $card['status']);
        self::assertSame('on_foot', $card['transport']);
        self::assertSame($created['price'], $card['price']);
        self::assertSame('RUB', $card['price']['currency']);
        self::assertSame(55.7558, $card['pickup']['coordinates']['latitude']);
        self::assertSame(37.6173, $card['pickup']['coordinates']['longitude']);

        self::assertSame([
            'id', 'number', 'trackingCode', 'status', 'transport', 'lightVehicleKind',
            'distanceKm', 'etaMinutes', 'price', 'breakdown', 'pickup', 'dropoff',
            'requestedAt', 'createdAt', 'updatedAt', 'cancelledAt',
        ], array_keys($card), 'Состав ответа ограничен белым списком полей.');

        foreach (['senderId', 'sender_id', 'ownerId', 'zoneCode', 'zone_code', 'version', 'email', 'phone', 'name'] as $forbidden) {
            self::assertArrayNotHasKey($forbidden, $card, \sprintf('В карточке не должно быть поля %s.', $forbidden));
        }
    }

    #[Test]
    public function itHidesForeignOrderAsMissing(): void
    {
        $client = static::createClient();
        $this->zone();
        $ownerToken = $this->tokenFor($client, 'card-first@example.com');
        $created = $this->createOrderViaApi($client, $ownerToken);

        $strangerToken = $this->tokenFor($client, 'card-stranger@example.com');
        $this->requestCard($client, $strangerToken, (string) $created['id']);

        self::assertResponseStatusCodeSame(404);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
        $foreign = $this->decode($client);

        $this->requestCard($client, $strangerToken, '00000000-0000-0000-0000-000000000000');

        self::assertResponseStatusCodeSame(404);
        $missing = $this->decode($client);

        self::assertSame('ORDER_NOT_FOUND', $foreign['code']);
        foreach (['type', 'title', 'status', 'detail', 'code'] as $field) {
            self::assertSame($foreign[$field], $missing[$field], \sprintf('Поле %s чужого и несуществующего заказа совпадает.', $field));
        }
    }

    #[Test]
    public function itReturnsAnyOrderToDispatcher(): void
    {
        $client = static::createClient();
        $this->zone();
        $ownerToken = $this->tokenFor($client, 'card-owner-2@example.com');
        $created = $this->createOrderViaApi($client, $ownerToken);

        $dispatcherToken = $this->tokenFor($client, 'card-dispatcher@example.com', Role::Dispatcher);
        $card = $this->getCard($client, $dispatcherToken, (string) $created['id']);

        self::assertSame($created['id'], $card['id']);
    }

    #[Test]
    public function itHidesOrderFromCourier(): void
    {
        $client = static::createClient();
        $this->zone();
        $ownerToken = $this->tokenFor($client, 'card-owner-3@example.com');
        $created = $this->createOrderViaApi($client, $ownerToken);

        $courierToken = $this->tokenFor($client, 'card-courier@example.com', Role::Courier);
        $this->requestCard($client, $courierToken, (string) $created['id']);

        self::assertResponseStatusCodeSame(404);
        self::assertSame('ORDER_NOT_FOUND', $this->decode($client)['code']);
    }

    #[Test]
    public function itRequiresToken(): void
    {
        $client = static::createClient();

        $client->request('GET', '/api/orders/00000000-0000-0000-0000-000000000000', server: [
            'HTTP_ACCEPT' => 'application/json',
        ]);

        self::assertResponseStatusCodeSame(401);
    }

    /**
     * @return array<string, mixed>
     */
    private function getCard(KernelBrowser $client, string $token, string $id): array
    {
        $this->requestCard($client, $token, $id);

        self::assertResponseStatusCodeSame(200);
        $card = $this->decode($client);
        self::assertIsArray($card);

        return $card;
    }

    private function requestCard(KernelBrowser $client, string $token, string $id): void
    {
        $client->request('GET', '/api/orders/'.$id, server: [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
        ]);
    }
}
