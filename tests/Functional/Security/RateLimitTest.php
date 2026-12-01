<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Tests\Support\IdentityScenarioTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Ограничение частоты: перебор пароля и рассылка писем.
 *
 * Число попыток берётся из конфигурации `courier.rate_limits`: тест не зависит
 * от магических значений, а просто делает на одну попытку больше лимита.
 */
final class RateLimitTest extends WebTestCase
{
    use IdentityScenarioTrait;

    #[Test]
    public function itLimitsPasswordBruteForce(): void
    {
        $client = static::createClient();
        // Счётчики лимитов в тестах хранятся в памяти процесса.
        $client->disableReboot();

        $userId = $this->registerUser('bruteforce@example.com', 'password123');
        $this->verifyUser($userId);

        $limit = (int) self::getContainer()->getParameter('courier.rate_limits.login_email.limit');

        for ($attempt = 1; $attempt <= $limit; ++$attempt) {
            $this->requestJson($client, 'POST', '/api/v1/auth/login', [
                'email' => 'bruteforce@example.com',
                'password' => 'wrong-password',
            ]);

            self::assertResponseStatusCodeSame(401, \sprintf('Попытка %d ещё в пределах лимита.', $attempt));
        }

        $this->requestJson($client, 'POST', '/api/v1/auth/login', [
            'email' => 'bruteforce@example.com',
            'password' => 'wrong-password',
        ]);

        self::assertResponseStatusCodeSame(429);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
        self::assertSame('RATE_LIMITED', $this->decode($client)['code']);
        self::assertTrue($client->getResponse()->headers->has('Retry-After'));
        self::assertGreaterThan(0, (int) $client->getResponse()->headers->get('Retry-After'));
    }

    #[Test]
    public function itLimitsPasswordResetRequests(): void
    {
        $client = static::createClient();
        $client->disableReboot();

        $limit = (int) self::getContainer()->getParameter('courier.rate_limits.password_forgot.limit');

        for ($attempt = 1; $attempt <= $limit; ++$attempt) {
            $this->requestJson($client, 'POST', '/api/v1/auth/password/forgot', ['email' => 'nobody@example.com']);
            self::assertResponseStatusCodeSame(202);
        }

        $this->requestJson($client, 'POST', '/api/v1/auth/password/forgot', ['email' => 'nobody@example.com']);

        self::assertResponseStatusCodeSame(429);
        self::assertSame('RATE_LIMITED', $this->decode($client)['code']);
        self::assertTrue($client->getResponse()->headers->has('Retry-After'));
    }

    #[Test]
    public function itLimitsResendVerificationRequests(): void
    {
        $client = static::createClient();
        $client->disableReboot();

        $userId = $this->registerUser('resend-limit@example.com', 'password123');
        $this->verifyUser($userId);
        $token = $this->login($client, 'resend-limit@example.com');

        $limit = (int) self::getContainer()->getParameter('courier.rate_limits.email_resend.limit');

        for ($attempt = 1; $attempt <= $limit; ++$attempt) {
            $this->requestJson($client, 'POST', '/api/v1/auth/email/resend', [], $token);
            self::assertResponseStatusCodeSame(202, \sprintf('Отправка %d ещё в пределах лимита.', $attempt));
        }

        $this->requestJson($client, 'POST', '/api/v1/auth/email/resend', [], $token);

        self::assertResponseStatusCodeSame(429);
        self::assertSame('RATE_LIMITED', $this->decode($client)['code']);
    }
}
