<?php

declare(strict_types=1);

namespace App\Tests\Functional\Tracking;

use App\Application\Shared\Port\Clock;
use App\Application\Tracking\Port\TrackingLinkIssuer;
use App\Tests\Support\IdentityScenarioTrait;
use App\Tests\Support\Order\OrderApiTrait;
use App\Tests\Support\Order\OrderScenarioTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Публичный трекинг через API Platform (FR-TRK-131…138, ЧТЗ 8.6).
 *
 * Подпись проверяется до обращения к данным: без подписи клиент не узнаёт,
 * существует ли заказ. Состав ответа закрыт белым списком полей.
 */
final class PublicTrackingResourceTest extends WebTestCase
{
    use IdentityScenarioTrait;
    use OrderApiTrait;
    use OrderScenarioTrait;

    #[Test]
    public function itRejectsRequestWithoutSignature(): void
    {
        $client = static::createClient();
        $trackingCode = $this->order($client);

        $client->request('GET', '/api/tracking/'.$trackingCode, server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(403);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
        self::assertSame('INVALID_SIGNATURE', $this->decode($client)['code']);
    }

    #[Test]
    public function itRejectsTamperedSignatureBeforeReadingData(): void
    {
        $client = static::createClient();
        $trackingCode = $this->order($client);
        $query = $this->linkQuery($trackingCode);

        $client->request(
            'GET',
            '/api/tracking/'.$trackingCode.'?expires='.$query['expires'].'&_hash=deadbeef',
            server: ['HTTP_ACCEPT' => 'application/json'],
        );

        self::assertResponseStatusCodeSame(403);
        self::assertSame('INVALID_SIGNATURE', $this->decode($client)['code']);

        // Подпись от другого кода не открывает заказ.
        $client->request(
            'GET',
            '/api/tracking/trk_0000000000000000?'.$query['query'],
            server: ['HTTP_ACCEPT' => 'application/json'],
        );

        self::assertResponseStatusCodeSame(403);
        self::assertSame('INVALID_SIGNATURE', $this->decode($client)['code']);
    }

    #[Test]
    public function itReturnsOnlyAllowedPublicFields(): void
    {
        $client = static::createClient();
        $trackingCode = $this->order($client);
        $query = $this->linkQuery($trackingCode);

        $client->request('GET', '/api/tracking/'.$trackingCode.'?'.$query['query'], server: [
            'HTTP_ACCEPT' => 'application/json',
        ]);

        self::assertResponseStatusCodeSame(200);
        $data = $this->decode($client);

        self::assertSame(
            ['status', 'statusLabel', 'etaMinutes', 'etaAt', 'district', 'updatedAt'],
            array_keys($data),
            'Состав ответа строго ограничен.',
        );
        self::assertSame('created', $data['status']);

        foreach (['address', 'street', 'house', 'coordinates', 'latitude', 'longitude', 'price', 'number', 'name', 'phone', 'courier'] as $forbidden) {
            self::assertArrayNotHasKey($forbidden, $data, \sprintf('Публичный ответ не должен содержать поле %s.', $forbidden));
        }
    }

    /**
     * Заказ, созданный штатным сценарием записи.
     */
    private function order(KernelBrowser $client): string
    {
        $this->zone('center');
        $senderToken = $this->tokenFor($client, 'api-tracking-'.bin2hex(random_bytes(4)).'@example.com');
        $order = $this->createOrderViaApi($client, $senderToken);

        return (string) $order['tracking_code'];
    }

    /**
     * Подписанные параметры ссылки, снятые с адреса, выданного приложением.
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
