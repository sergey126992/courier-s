<?php

declare(strict_types=1);

namespace App\Tests\Functional\Pricing;

use App\Tests\Support\IdentityScenarioTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Параметры транспорта через API Platform (пункт 33 плана).
 *
 * Ресурс — проекция типизированной конфигурации `courier.pricing`: пределы,
 * ставки, скорости, час пик, парковка и время операций. Расчёта здесь нет.
 */
final class TransportRulesTest extends WebTestCase
{
    use IdentityScenarioTrait;

    #[Test]
    public function itReturnsAllTransportRulesFromConfiguration(): void
    {
        $client = static::createClient();
        $rules = $this->getRules($client, $this->token($client));

        self::assertSame(['on_foot', 'light', 'car'], array_column($rules, 'transport'));

        $car = $this->rule($rules, 'car');
        self::assertSame(100000, $car['maxWeightGrams']);
        self::assertSame(20.0, (float) $car['maxRadiusKm']);
        self::assertSame(['amount' => 24900, 'currency' => 'RUB'], $car['baseRate']);
        self::assertSame(['amount' => 3500, 'currency' => 'RUB'], $car['ratePerKm']);
        self::assertSame(25.0, (float) $car['speed']['speed_km_h']);
        self::assertSame(18.0, (float) $car['speed']['peak_speed_km_h']);
        self::assertSame(0.15, (float) $car['speed']['peak_surcharge']);
        self::assertSame(5, $car['handlingMinutes']);
        self::assertSame(['amount' => 5000, 'currency' => 'RUB'], $car['parkingFee']);
        self::assertSame([], $car['kindSpeeds']);

        $light = $this->rule($rules, 'light');
        self::assertSame(7, $light['handlingMinutes']);
        self::assertNull($light['speed']['peak_speed_km_h']);
        self::assertSame(15.0, (float) $light['kindSpeeds']['bicycle']);
        self::assertNull($light['parkingFee']);

        $onFoot = $this->rule($rules, 'on_foot');
        self::assertSame(3000, $onFoot['maxWeightGrams']);
        self::assertSame(9900, $onFoot['baseRate']['amount']);
        self::assertSame(0.0, (float) $onFoot['speed']['peak_surcharge']);
    }

    #[Test]
    public function itRequiresToken(): void
    {
        $client = static::createClient();

        $client->request('GET', '/api/transport-rules', server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(401);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function getRules(KernelBrowser $client, string $token): array
    {
        $client->request('GET', '/api/transport-rules', server: [
            'HTTP_ACCEPT' => 'application/ld+json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
        ]);

        self::assertResponseStatusCodeSame(200);
        $data = $this->decode($client);

        /** @var list<array<string, mixed>> $rules */
        $rules = $data['member'] ?? $data;
        self::assertIsArray($rules);
        self::assertCount(3, $rules);

        return $rules;
    }

    /**
     * @param list<array<string, mixed>> $rules
     *
     * @return array<string, mixed>
     */
    private function rule(array $rules, string $transport): array
    {
        foreach ($rules as $rule) {
            if ($transport === $rule['transport']) {
                return $rule;
            }
        }

        self::fail(\sprintf('Правило для транспорта %s не найдено.', $transport));
    }

    private function token(KernelBrowser $client): string
    {
        $userId = $this->registerUser('transport-rules@example.com');
        $this->verifyUser($userId);

        return $this->login($client, 'transport-rules@example.com');
    }
}
