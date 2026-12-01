<?php

declare(strict_types=1);

namespace App\Tests\Support\Order;

use App\Domain\Identity\Role;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * Подготовка HTTP-сценариев заказов: пользователь с токеном и тело запроса.
 *
 * Тело собирается по контракту ЧТЗ 8.2, поэтому тесты проверяют именно тот
 * формат, который увидит клиент.
 */
trait OrderApiTrait
{
    /**
     * Создаёт подтверждённого пользователя нужной роли и возвращает токен.
     */
    private function tokenFor(KernelBrowser $client, string $email, Role $role = Role::Sender): string
    {
        $this->createUserWithRole($email, $role);

        return $this->login($client, $email);
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function orderPayload(array $overrides = []): array
    {
        $payload = [
            'pickup' => [
                'district' => 'Тверской',
                'street' => 'Тверская',
                'house' => '1',
                'latitude' => 55.7558,
                'longitude' => 37.6173,
            ],
            'dropoff' => [
                'district' => 'Арбат',
                'street' => 'Арбатская',
                'house' => '2',
                'latitude' => 55.7500,
                'longitude' => 37.6000,
            ],
            'parcel' => [
                'weight_grams' => 1500,
                'dimensions' => ['length' => 30, 'width' => 20, 'height' => 10],
            ],
            'transport' => 'on_foot',
        ];

        return array_replace_recursive($payload, $overrides);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function postOrder(KernelBrowser $client, ?string $token, array $payload, ?string $key): void
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];

        if (null !== $token) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
        }

        if (null !== $key) {
            $server['HTTP_IDEMPOTENCY_KEY'] = $key;
        }

        $client->request('POST', '/api/v1/orders', server: $server, content: json_encode($payload, \JSON_THROW_ON_ERROR));
    }

    private function idempotencyKey(): string
    {
        return 'order-'.bin2hex(random_bytes(12));
    }

    /**
     * Создаёт заказ через API и возвращает его представление.
     *
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function createOrderViaApi(KernelBrowser $client, string $token, array $overrides = []): array
    {
        $this->postOrder($client, $token, $this->orderPayload($overrides), $this->idempotencyKey());
        self::assertResponseStatusCodeSame(201);

        $data = $this->decode($client)['data'] ?? [];
        self::assertIsArray($data);

        return $data;
    }

    private function cancelOrder(KernelBrowser $client, string $token, string $orderId): void
    {
        $client->request('POST', '/api/v1/orders/'.$orderId.'/cancel', server: [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
        ]);
    }
}
