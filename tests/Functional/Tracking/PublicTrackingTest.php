<?php

declare(strict_types=1);

namespace App\Tests\Functional\Tracking;

use App\Application\Shared\Port\Clock;
use App\Application\Tracking\Port\TrackingLinkIssuer;
use App\Tests\Support\Dispatch\DispatchScenarioTrait;
use App\Tests\Support\IdentityScenarioTrait;
use App\Tests\Support\Order\OrderApiTrait;
use App\Tests\Support\Order\OrderScenarioTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Публичный и внутренний трекинг (FR-TRK-121…138, ЧТЗ 8.5–8.6).
 */
final class PublicTrackingTest extends WebTestCase
{
    use DispatchScenarioTrait;
    use IdentityScenarioTrait;
    use OrderApiTrait;
    use OrderScenarioTrait;

    #[Test]
    public function itRejectsLinkWithoutSignature(): void
    {
        $client = static::createClient();
        [, , $trackingCode] = $this->order($client, 'track-unsigned@example.com');

        $client->request('GET', '/api/v1/tracking/'.$trackingCode, server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('INVALID_SIGNATURE', $this->decode($client)['code']);
    }

    #[Test]
    public function itRejectsTamperedSignature(): void
    {
        $client = static::createClient();
        [, , $trackingCode] = $this->order($client, 'track-tampered@example.com');
        $query = $this->linkQuery($trackingCode);

        $client->request(
            'GET',
            '/api/v1/tracking/'.$trackingCode.'?expires='.$query['expires'].'&_hash=deadbeef',
            server: ['HTTP_ACCEPT' => 'application/json'],
        );

        self::assertResponseStatusCodeSame(403);
        self::assertSame('INVALID_SIGNATURE', $this->decode($client)['code']);
    }

    #[Test]
    public function itReturnsOnlyAllowedPublicFields(): void
    {
        $client = static::createClient();
        [, , $trackingCode] = $this->order($client, 'track-public@example.com');
        $query = $this->linkQuery($trackingCode);

        $client->request('GET', '/api/v1/tracking/'.$trackingCode.'?'.$query['query'], server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(200);
        $data = $this->decode($client)['data'];
        self::assertIsArray($data);
        self::assertSame(['status', 'status_label', 'eta_minutes', 'eta_at', 'district', 'updated_at'], array_keys($data));

        foreach (['address', 'street', 'house', 'latitude', 'longitude', 'price', 'number', 'name', 'phone', 'courier'] as $forbidden) {
            self::assertArrayNotHasKey($forbidden, $data, \sprintf('Публичный ответ не должен содержать поле %s', $forbidden));
        }
    }

    #[Test]
    public function itRendersPublicPage(): void
    {
        $client = static::createClient();
        [, , $trackingCode] = $this->order($client, 'track-page@example.com');
        $query = $this->linkQuery($trackingCode);

        $client->request('GET', '/tracking/'.$trackingCode.'?'.$query['query']);

        self::assertResponseStatusCodeSame(200);
        $content = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Трекинг заказа', $content);
        self::assertStringContainsString('Создан', $content);
    }

    #[Test]
    public function itRejectsPageWithoutSignature(): void
    {
        $client = static::createClient();
        [, , $trackingCode] = $this->order($client, 'track-page-invalid@example.com');

        $client->request('GET', '/tracking/'.$trackingCode);

        self::assertResponseStatusCodeSame(403);
    }

    #[Test]
    public function itReturnsTrackingLinkForOwner(): void
    {
        $client = static::createClient();
        [$senderToken, $orderId, $trackingCode] = $this->order($client, 'track-link@example.com');

        $client->request('GET', '/api/v1/orders/'.$orderId.'/tracking-link', server: $this->authHeaders($senderToken));

        self::assertResponseStatusCodeSame(200);
        $data = $this->decode($client)['data'];
        self::assertIsArray($data);
        self::assertStringContainsString('/api/v1/tracking/'.$trackingCode, $data['url']);
        self::assertIsString($data['expires_at']);

        // Повторный запрос создаёт новую ссылку со своим сроком.
        $client->request('GET', '/api/v1/orders/'.$orderId.'/tracking-link', server: $this->authHeaders($senderToken));
        self::assertResponseStatusCodeSame(200);
        self::assertIsString($this->decode($client)['data']['url']);
    }

    #[Test]
    public function itShowsInternalTrackingToOwnerAndHidesFromStrangers(): void
    {
        $client = static::createClient();
        [$senderToken, $orderId] = $this->order($client, 'track-internal@example.com');

        $client->request('GET', '/api/v1/orders/'.$orderId.'/tracking', server: $this->authHeaders($senderToken));

        self::assertResponseStatusCodeSame(200);
        $data = $this->decode($client)['data'];
        self::assertIsArray($data);
        self::assertSame('planned', $data['eta_source']);
        self::assertNull($data['remaining_eta_minutes']);
        self::assertSame([], $data['points']);

        $strangerToken = $this->tokenFor($client, 'track-stranger@example.com');
        $client->request('GET', '/api/v1/orders/'.$orderId.'/tracking', server: $this->authHeaders($strangerToken));

        self::assertResponseStatusCodeSame(404);
    }

    #[Test]
    public function itDropsPublicCacheAfterStatusChange(): void
    {
        $client = static::createClient();
        [$senderToken, $orderId, $trackingCode] = $this->order($client, 'track-cache@example.com');
        $query = $this->linkQuery($trackingCode);
        $uri = '/api/v1/tracking/'.$trackingCode.'?'.$query['query'];

        $client->request('GET', $uri, server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertSame('created', $this->decode($client)['data']['status']);

        $this->cancelOrder($client, $senderToken, $orderId);
        self::assertResponseStatusCodeSame(200);

        $client->request('GET', $uri, server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertSame('cancelled', $this->decode($client)['data']['status']);
    }

    /**
     * @return array{0: string, 1: string, 2: string} токен отправителя, id заказа, код трекинга
     */
    private function order(KernelBrowser $client, string $email): array
    {
        $this->zone('center');
        $senderToken = $this->tokenFor($client, $email);
        $order = $this->createOrderViaApi($client, $senderToken);

        return [$senderToken, (string) $order['id'], (string) $order['tracking_code']];
    }

    /**
     * Подписанные параметры публичной ссылки, снятые с адреса, выданного приложением.
     *
     * @return array{query: string, expires: string}
     */
    private function linkQuery(string $trackingCode): array
    {
        $issuer = self::getContainer()->get('app.test.tracking_link_issuer');
        self::assertInstanceOf(TrackingLinkIssuer::class, $issuer);
        $clock = self::getContainer()->get(Clock::class);
        self::assertInstanceOf(Clock::class, $clock);

        $link = $issuer->issue($trackingCode, $clock->now());
        $query = (string) parse_url($link['url'], \PHP_URL_QUERY);

        return ['query' => $query, 'expires' => (string) explode('&', $query)[0]];
    }
}
