<?php

declare(strict_types=1);

namespace App\Tests\Functional\Geography;

use App\Factory\Geography\ZoneFactory;
use App\Tests\Support\IdentityScenarioTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Список зон через API Platform (ADR-0004: чтение декларативно).
 *
 * Ресурс отдаёт read-модель: код, название, границу, ставку и районы зоны.
 */
final class ZoneCollectionTest extends WebTestCase
{
    use IdentityScenarioTrait;

    #[Test]
    public function itReturnsZoneList(): void
    {
        $client = static::createClient();
        $this->createDemoZones();
        $token = $this->token($client);

        $this->getZones($client, $token);

        self::assertResponseStatusCodeSame(200);

        $data = $this->decode($client);
        $zones = $data['member'] ?? $data;

        self::assertIsArray($zones);
        self::assertCount(2, $zones);

        $codes = array_column($zones, 'code');
        self::assertSame(['center', 'north'], $codes, 'Список отсортирован по коду.');

        $center = $zones[0];
        self::assertSame('Центр', $center['name']);
        self::assertSame(14900, $center['baseFee']['amount']);
        self::assertSame('RUB', $center['baseFee']['currency']);
        self::assertTrue($center['isActive']);
        self::assertSame('Polygon', $center['boundary']['type']);
        self::assertIsArray($center['boundary']['coordinates']);
    }

    #[Test]
    public function itPaginates(): void
    {
        $client = static::createClient();
        $this->createDemoZones();
        $token = $this->token($client);

        $this->getZones($client, $token, '?page=2');

        self::assertResponseStatusCodeSame(200);

        $data = $this->decode($client);
        $zones = $data['member'] ?? $data;

        self::assertSame([], $zones, 'На второй странице данных нет: размер страницы больше списка.');
    }

    #[Test]
    public function itRequiresAuthentication(): void
    {
        $client = static::createClient();

        $client->request('GET', '/api/zones', server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(401);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
    }

    private function getZones(KernelBrowser $client, string $token, string $query = ''): void
    {
        $client->request('GET', '/api/zones'.$query, server: [
            'HTTP_ACCEPT' => 'application/ld+json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
        ]);
    }

    private function createDemoZones(): void
    {
        ZoneFactory::createOne([
            'code' => 'center',
            'name' => 'Центр',
            'boundary' => [
                'type' => 'Polygon',
                'coordinates' => [[[37.610, 55.745], [37.610, 55.760], [37.635, 55.760], [37.635, 55.745], [37.610, 55.745]]],
            ],
            'baseFeeAmount' => 14900,
        ]);

        ZoneFactory::createOne([
            'code' => 'north',
            'name' => 'Север',
            'boundary' => [
                'type' => 'Polygon',
                'coordinates' => [[[37.560, 55.780], [37.560, 55.820], [37.640, 55.820], [37.640, 55.780], [37.560, 55.780]]],
            ],
            'baseFeeAmount' => 19900,
        ]);
    }

    private function token(KernelBrowser $client): string
    {
        $userId = $this->registerUser('zones@example.com');
        $this->verifyUser($userId);

        return $this->login($client, 'zones@example.com');
    }
}
