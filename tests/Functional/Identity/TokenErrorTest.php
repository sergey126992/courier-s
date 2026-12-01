<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity;

use App\Application\Identity\Port\PasswordResetRepository;
use App\Application\Identity\RequestPasswordReset;
use App\Application\Identity\ResetPassword;
use App\Tests\Support\IdentityScenarioTrait;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWSProvider\JWSProviderInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Ошибки токена: единый формат RFC 7807 и различимые коды.
 */
final class TokenErrorTest extends WebTestCase
{
    use IdentityScenarioTrait;

    #[Test]
    public function itReturnsProblemJsonWhenTokenIsMissing(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/v1/profile', server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(401);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
        $data = $this->decode($client);
        self::assertSame('UNAUTHORIZED', $data['code']);
        self::assertSame(401, $data['status']);
        self::assertArrayHasKey('request_id', $data);
        self::assertNotSame('', (string) $data['request_id']);
    }

    #[Test]
    public function itReturnsProblemJsonWhenTokenIsBroken(): void
    {
        $client = static::createClient();
        $this->requestJson($client, 'GET', '/api/v1/profile', [], 'not-a-jwt');

        self::assertResponseStatusCodeSame(401);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
        self::assertSame('TOKEN_INVALID', $this->decode($client)['code']);
    }

    #[Test]
    public function itReturnsProblemJsonWhenTokenIsRevoked(): void
    {
        $client = static::createClient();
        $userId = $this->registerUser('token-revoked@example.com');
        $this->verifyUser($userId);
        $token = $this->login($client, 'token-revoked@example.com');

        $this->requestJson($client, 'POST', '/api/v1/auth/logout', [], $token);
        self::assertResponseStatusCodeSame(204);

        $this->requestJson($client, 'GET', '/api/v1/profile', [], $token);
        self::assertResponseStatusCodeSame(401);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
        self::assertSame('TOKEN_INVALID', $this->decode($client)['code']);
    }

    #[Test]
    public function itReturnsProblemJsonWhenTokenIsExpired(): void
    {
        $client = static::createClient();
        $userId = $this->registerUser('token-expired@example.com');
        $this->verifyUser($userId);

        $provider = self::getContainer()->get(JWSProviderInterface::class);
        self::assertInstanceOf(JWSProviderInterface::class, $provider);

        $expiredToken = (string) $provider->create([
            'sub' => $userId,
            'jti' => 'expired-token',
            'ver' => 0,
            'iat' => time() - 7200,
            'exp' => time() - 3600,
        ])->getToken();

        $this->requestJson($client, 'GET', '/api/v1/profile', [], $expiredToken);

        self::assertResponseStatusCodeSame(401);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
        self::assertSame('TOKEN_EXPIRED', $this->decode($client)['code']);
    }

    #[Test]
    public function itRejectsTokenIssuedBeforePasswordChange(): void
    {
        $client = static::createClient();
        $userId = $this->registerUser('token-version@example.com');
        $this->verifyUser($userId);
        $oldToken = $this->login($client, 'token-version@example.com');

        // Меняем пароль через сценарий восстановления: версия токенов растёт.
        $rawToken = 'version-check-token';
        $resetTokens = self::getContainer()->get(PasswordResetRepository::class);
        self::assertInstanceOf(PasswordResetRepository::class, $resetTokens);
        $resetTokens->replaceForUser($userId, RequestPasswordReset::hashToken($rawToken), new \DateTimeImmutable('+1 hour'));

        $resetPassword = self::getContainer()->get(ResetPassword::class);
        self::assertInstanceOf(ResetPassword::class, $resetPassword);
        $resetPassword($rawToken, 'new-password-456');

        $this->requestJson($client, 'GET', '/api/v1/profile', [], $oldToken);

        self::assertResponseStatusCodeSame(401);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
        self::assertSame('TOKEN_INVALID', $this->decode($client)['code']);
    }
}
