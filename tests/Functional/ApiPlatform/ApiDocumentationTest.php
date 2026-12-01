<?php

declare(strict_types=1);

namespace App\Tests\Functional\ApiPlatform;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Встроенная документация API (пункты 33 и 34 плана).
 *
 * Чтение описывает API Platform на `/api/docs`, запись и аутентификацию —
 * Nelmio на `/api/v1/docs`. Обе страницы открыты: это описание контрактов,
 * а не данные.
 */
final class ApiDocumentationTest extends WebTestCase
{
    #[Test]
    public function apiPlatformDocumentationIsOpen(): void
    {
        $client = static::createClient();

        $client->request('GET', '/api/docs');

        self::assertResponseIsSuccessful();
    }

    #[Test]
    public function writeOperationsDocumentationIsOpen(): void
    {
        $client = static::createClient();

        $client->request('GET', '/api/v1/docs');

        self::assertResponseIsSuccessful();
    }

    #[Test]
    public function writeSpecificationDescribesOrderCreation(): void
    {
        $client = static::createClient();
        $specification = $this->specification($client);

        $operation = $specification['paths']['/api/v1/orders']['post'] ?? null;
        self::assertIsArray($operation, 'Операция создания заказа описана.');
        self::assertNotSame('', (string) $operation['summary']);
        self::assertNotSame('', (string) $operation['description']);

        $headers = array_column($operation['parameters'] ?? [], 'name');
        self::assertContains('Idempotency-Key', $headers, 'Требование ключа идемпотентности описано.');

        self::assertArrayHasKey('201', $operation['responses']);
        self::assertArrayHasKey('422', $operation['responses']);
        self::assertArrayHasKey('409', $operation['responses']);

        self::assertArrayHasKey('CreateOrderRequest', $specification['components']['schemas'], 'Схема запроса выведена из DTO.');
        self::assertArrayHasKey('Problem', $specification['components']['schemas'], 'Ошибки описаны единой схемой RFC 7807.');
    }

    #[Test]
    public function everyWriteOperationHasDescriptionAndSecurity(): void
    {
        $client = static::createClient();
        $specification = $this->specification($client);

        $publicOperations = [
            '/api/v1/auth/register' => 'post',
            '/api/v1/auth/login' => 'post',
            '/api/v1/auth/password/forgot' => 'post',
            '/api/v1/auth/password/reset' => 'post',
            '/api/v1/auth/email/verify/{id}/{hash}' => 'post',
        ];

        $documented = [];

        foreach ($specification['paths'] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                if ('get' === $method || !\is_array($operation)) {
                    continue;
                }

                $documented[$path] = true;
                self::assertNotSame('', (string) ($operation['summary'] ?? ''), \sprintf('У операции %s %s есть назначение.', $method, $path));
                self::assertNotEmpty($operation['responses'] ?? [], \sprintf('У операции %s %s описаны коды ответов.', $method, $path));

                if (!isset($publicOperations[$path])) {
                    self::assertSame([['bearerAuth' => []]], $operation['security'] ?? null, \sprintf('Операция %s %s требует токен.', $method, $path));
                }
            }
        }

        foreach (array_keys($publicOperations) as $path) {
            self::assertArrayHasKey($path, $documented, \sprintf('Операция %s описана.', $path));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function specification(KernelBrowser $client): array
    {
        $client->request('GET', '/api/v1/docs.json');

        self::assertResponseIsSuccessful();

        $content = (string) $client->getResponse()->getContent();
        $specification = json_decode($content, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($specification);

        return $specification;
    }
}
