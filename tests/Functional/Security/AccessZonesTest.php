<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Domain\Identity\Role;
use App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord;
use App\Tests\Support\IdentityScenarioTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Закрытые зоны и разграничение доступа (FR-IDN-307, FR-API-104…106).
 */
final class AccessZonesTest extends WebTestCase
{
    use IdentityScenarioTrait;

    #[Test]
    public function itRedirectsGuestFromTheCabinet(): void
    {
        $client = static::createClient();
        $client->request('GET', '/profile');

        self::assertResponseRedirects('/login');
    }

    #[Test]
    public function itRejectsGuestOnProfileApi(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/v1/profile', server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(401);
        self::assertSame('UNAUTHORIZED', $this->decode($client)['code']);
    }

    #[Test]
    public function itRejectsGuestOnProfileByIdApi(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/v1/users/01a20000-0000-7000-8000-000000000000', server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(401);
    }

    #[Test]
    public function itShowsOwnProfileById(): void
    {
        $client = static::createClient();
        $userId = $this->registerUser('own-profile@example.com');
        $this->verifyUser($userId);
        $token = $this->login($client, 'own-profile@example.com');

        $this->requestJson($client, 'GET', '/api/v1/users/'.$userId, [], $token);

        self::assertResponseStatusCodeSame(200);
        self::assertSame('own-profile@example.com', $this->decode($client)['email']);
    }

    #[Test]
    public function itHidesForeignProfileBehindNotFound(): void
    {
        $client = static::createClient();
        $userId = $this->registerUser('owner-one@example.com');
        $this->verifyUser($userId);
        $strangerId = $this->registerUser('stranger-one@example.com');
        $this->verifyUser($strangerId);

        $token = $this->login($client, 'stranger-one@example.com');
        $this->requestJson($client, 'GET', '/api/v1/users/'.$userId, [], $token);

        self::assertResponseStatusCodeSame(404);
        self::assertSame('USER_NOT_FOUND', $this->decode($client)['code']);
    }

    #[Test]
    public function itHidesUnknownProfileBehindTheSameNotFound(): void
    {
        $client = static::createClient();
        $userId = $this->registerUser('known-user@example.com');
        $this->verifyUser($userId);
        $token = $this->login($client, 'known-user@example.com');

        $this->requestJson($client, 'GET', '/api/v1/users/01a20000-0000-7000-8000-000000000000', [], $token);

        self::assertResponseStatusCodeSame(404);
        self::assertSame('USER_NOT_FOUND', $this->decode($client)['code']);
    }

    #[Test]
    public function itLetsCourierSeeOnlyOwnProfile(): void
    {
        $client = static::createClient();
        $senderId = $this->registerUser('sender-for-courier@example.com');
        $this->verifyUser($senderId);

        $courierId = $this->createUserWithRole('courier-zone@example.com', Role::Courier);
        $token = $this->login($client, 'courier-zone@example.com');

        $this->requestJson($client, 'GET', '/api/v1/users/'.$courierId, [], $token);
        self::assertResponseStatusCodeSame(200);

        $this->requestJson($client, 'GET', '/api/v1/users/'.$senderId, [], $token);
        self::assertResponseStatusCodeSame(404);
    }

    #[Test]
    public function itDoesNotLetDispatcherReadForeignProfile(): void
    {
        $client = static::createClient();
        $senderId = $this->registerUser('sender-for-dispatcher@example.com');
        $this->verifyUser($senderId);
        $this->createUserWithRole('dispatcher-zone@example.com', Role::Dispatcher);

        $token = $this->login($client, 'dispatcher-zone@example.com');
        $this->requestJson($client, 'GET', '/api/v1/users/'.$senderId, [], $token);

        self::assertResponseStatusCodeSame(404);
    }

    #[Test]
    public function itLetsAdminReadForeignProfile(): void
    {
        $client = static::createClient();
        $senderId = $this->registerUser('sender-for-admin@example.com');
        $this->verifyUser($senderId);
        $this->createUserWithRole('admin-zone@example.com', Role::Admin);

        $token = $this->login($client, 'admin-zone@example.com');
        $this->requestJson($client, 'GET', '/api/v1/users/'.$senderId, [], $token);

        self::assertResponseStatusCodeSame(200);
        self::assertSame('sender-for-admin@example.com', $this->decode($client)['email']);
    }

    #[Test]
    public function itRendersTheCabinetForAuthenticatedUser(): void
    {
        $client = static::createClient();
        $userId = $this->registerUser('cabinet@example.com');
        $this->verifyUser($userId);

        $client->loginUser($this->userRecord('cabinet@example.com'));
        $client->request('GET', '/profile');

        self::assertResponseStatusCodeSame(200);
        $content = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('cabinet@example.com', $content);
    }

    #[Test]
    public function itIgnoresSwitchUserOutsideDevelopment(): void
    {
        $client = static::createClient();
        $targetId = $this->registerUser('switch-target@example.com');
        $this->verifyUser($targetId);
        $this->createUserWithRole('switch-admin@example.com', Role::Admin);

        $client->loginUser($this->userRecord('switch-admin@example.com'));
        $client->request('GET', '/profile?_switch_user=switch-target%40example.com');

        self::assertResponseStatusCodeSame(200);
        $content = (string) $client->getResponse()->getContent();
        // Тестовое окружение не даёт права на переключение: остаёмся собой.
        self::assertStringContainsString('switch-admin@example.com', $content);
        self::assertStringNotContainsString('switch-target@example.com', $content);
    }

    #[Test]
    public function itEnablesSwitchUserOnlyForDevelopment(): void
    {
        $root = \dirname(__DIR__, 3);

        $devConfig = Yaml::parseFile($root.'/config/packages/dev/security.yaml');
        self::assertIsArray($devConfig);
        $devMain = $devConfig['security']['firewalls']['main'] ?? [];
        self::assertArrayHasKey('switch_user', $devMain);
        self::assertSame('ROLE_ALLOWED_TO_SWITCH', $devMain['switch_user']['role'] ?? null);

        // В общем конфиге переключения нет, отдельного prod-конфига не существует.
        $baseConfig = Yaml::parseFile($root.'/config/packages/security.yaml');
        self::assertIsArray($baseConfig);
        self::assertArrayNotHasKey('switch_user', $baseConfig['security']['firewalls']['main'] ?? []);
        self::assertFileDoesNotExist($root.'/config/packages/prod/security.yaml');
    }

    private function userRecord(string $email): UserRecord
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $record = $entityManager->getRepository(UserRecord::class)->findOneBy(['email' => $email]);
        self::assertInstanceOf(UserRecord::class, $record);

        return $record;
    }
}
