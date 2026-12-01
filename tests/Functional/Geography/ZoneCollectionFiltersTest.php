<?php

declare(strict_types=1);

namespace App\Tests\Functional\Geography;

use App\Factory\Geography\ZoneFactory;
use App\Infrastructure\Persistence\Doctrine\Entity\Geography\ServiceAreaRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Geography\ZoneRecord;
use App\Tests\Support\IdentityScenarioTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * Фильтры списка зон через API Platform (пункт 33 плана).
 *
 * Фильтры работают по read-модели: код, активность и район зоны. Пагинация
 * проверяется отдельно в {@see ZoneCollectionTest}.
 */
final class ZoneCollectionFiltersTest extends WebTestCase
{
    use IdentityScenarioTrait;

    #[Test]
    public function itFiltersByCode(): void
    {
        $client = static::createClient();
        $this->zone('center', 'Центр');
        $this->zone('north', 'Север');
        $token = $this->token($client);

        $zones = $this->getZones($client, $token, '?code=north');

        self::assertCount(1, $zones);
        self::assertSame('north', $zones[0]['code']);
    }

    #[Test]
    public function itFiltersByActivity(): void
    {
        $client = static::createClient();
        $this->zone('center', 'Центр');
        $this->zone('north', 'Север', false);
        $token = $this->token($client);

        $inactive = $this->getZones($client, $token, '?active=false');
        self::assertCount(1, $inactive);
        self::assertSame('north', $inactive[0]['code']);
        self::assertFalse($inactive[0]['isActive']);

        $active = $this->getZones($client, $token, '?active=true');
        self::assertCount(1, $active);
        self::assertSame('center', $active[0]['code']);
    }

    #[Test]
    public function itFiltersByDistrict(): void
    {
        $client = static::createClient();
        $center = $this->zone('center', 'Центр');
        $this->zone('north', 'Север');
        $token = $this->token($client);
        $this->serviceArea($center, 'Тверской');

        $zones = $this->getZones($client, $token, '?district='.rawurlencode('Тверской'));

        self::assertCount(1, $zones);
        self::assertSame('center', $zones[0]['code']);
        self::assertSame(['Тверской'], $zones[0]['districts']);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function getZones(KernelBrowser $client, string $token, string $query): array
    {
        $client->request('GET', '/api/zones'.$query, server: [
            'HTTP_ACCEPT' => 'application/ld+json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
        ]);

        self::assertResponseStatusCodeSame(200);
        $data = $this->decode($client);

        /** @var list<array<string, mixed>> $zones */
        $zones = $data['member'] ?? $data;

        return $zones;
    }

    private function zone(string $code, string $name, bool $isActive = true): ZoneRecord
    {
        return ZoneFactory::createOne([
            'code' => $code,
            'name' => $name,
            'isActive' => $isActive,
        ]);
    }

    private function serviceArea(ZoneRecord $zone, string $district): void
    {
        $manager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $manager);

        $manager->persist(new ServiceAreaRecord(
            Uuid::v7(),
            $zone,
            $district,
            [
                'type' => 'Polygon',
                'coordinates' => [[[37.60, 55.74], [37.60, 55.78], [37.66, 55.78], [37.66, 55.74], [37.60, 55.74]]],
            ],
        ));
        $manager->flush();
    }

    private function token(KernelBrowser $client): string
    {
        $userId = $this->registerUser('zone-filters@example.com');
        $this->verifyUser($userId);

        return $this->login($client, 'zone-filters@example.com');
    }
}
