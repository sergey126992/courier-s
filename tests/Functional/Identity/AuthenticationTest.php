<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity;

use App\Tests\Support\IdentityScenarioTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Вход, токен доступа и выход.
 */
final class AuthenticationTest extends WebTestCase
{
    use IdentityScenarioTrait;

    #[Test]
    public function itRejectsUnverifiedUser(): void
    {
        $client = static::createClient();
        $this->registerUser('unverified@example.com');

        $this->requestJson($client, 'POST', '/api/v1/auth/login', [
            'email' => 'unverified@example.com',
            'password' => 'password123',
        ]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('EMAIL_NOT_VERIFIED', $this->decode($client)['code']);
    }

    #[Test]
    public function itRejectsWrongPasswordWithoutLeakingReason(): void
    {
        $client = static::createClient();
        $userId = $this->registerUser('wrong-pass@example.com');
        $this->verifyUser($userId);

        $this->requestJson($client, 'POST', '/api/v1/auth/login', [
            'email' => 'wrong-pass@example.com',
            'password' => 'another-password',
        ]);

        self::assertResponseStatusCodeSame(401);
        $data = $this->decode($client);
        self::assertSame('INVALID_CREDENTIALS', $data['code']);
        self::assertSame('Неверный email или пароль.', $data['detail']);
    }

    #[Test]
    public function itIssuesTokenForVerifiedUser(): void
    {
        $client = static::createClient();
        $userId = $this->registerUser('token@example.com');
        $this->verifyUser($userId);

        $token = $this->login($client, 'Token@Example.com');

        self::assertResponseStatusCodeSame(200);
        self::assertNotSame('', $token);
        self::assertMatchesRegularExpression('/^[\w-]+\.[\w-]+\.[\w-]+$/', $token);
    }

    #[Test]
    public function itRequiresTokenForProfile(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/v1/profile', server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(401);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
        self::assertSame('UNAUTHORIZED', $this->decode($client)['code']);
    }

    #[Test]
    public function itRevokesTokenOnLogout(): void
    {
        $client = static::createClient();
        // Список отозванных токенов в тестах хранится в памяти процесса,
        // поэтому контейнер между запросами не перезапускаем.
        $client->disableReboot();
        $userId = $this->registerUser('logout@example.com');
        $this->verifyUser($userId);

        $token = $this->login($client, 'logout@example.com');

        $this->requestJson($client, 'GET', '/api/v1/profile', [], $token);
        self::assertResponseStatusCodeSame(200);

        $this->requestJson($client, 'POST', '/api/v1/auth/logout', [], $token);
        self::assertResponseStatusCodeSame(204);
        self::assertSame('', (string) $client->getResponse()->getContent());

        // Тот же токен после выхода больше не действует.
        $this->requestJson($client, 'GET', '/api/v1/profile', [], $token);
        self::assertResponseStatusCodeSame(401);
    }
}
