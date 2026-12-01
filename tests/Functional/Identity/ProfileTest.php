<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity;

use App\Application\Identity\Port\UserAccountRepository;
use App\Application\Identity\UpdateProfile;
use App\Domain\Identity\Exception\EmailNotVerified;
use App\Tests\Support\IdentityScenarioTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Свой профиль: чтение и изменение.
 */
final class ProfileTest extends WebTestCase
{
    use IdentityScenarioTrait;

    #[Test]
    public function itReturnsOwnProfile(): void
    {
        $client = static::createClient();
        $userId = $this->registerUser('profile@example.com');
        $this->verifyUser($userId);

        $token = $this->login($client, 'profile@example.com');

        $this->requestJson($client, 'GET', '/api/v1/profile', [], $token);

        self::assertResponseStatusCodeSame(200);
        $data = $this->decode($client);
        self::assertSame($userId, $data['id']);
        self::assertSame('profile@example.com', $data['email']);
        self::assertSame('sender', $data['role']);
        self::assertTrue($data['email_verified']);
    }

    #[Test]
    public function itUpdatesOwnProfile(): void
    {
        $client = static::createClient();
        $userId = $this->registerUser('update@example.com');
        $this->verifyUser($userId);

        $token = $this->login($client, 'update@example.com');

        $this->requestJson($client, 'PATCH', '/api/v1/profile', [
            'name' => 'Пётр Обновлённый',
            'phone' => '+7 999 111-22-33',
            'company' => 'ИП Петров',
        ], $token);

        self::assertResponseStatusCodeSame(200);
        $data = $this->decode($client);
        self::assertSame('Пётр Обновлённый', $data['name']);
        self::assertSame('+7 999 111-22-33', $data['phone']);
        self::assertSame('ИП Петров', $data['company']);
        // Роль не изменилась.
        self::assertSame('sender', $data['role']);
    }

    #[Test]
    public function itForbidsRoleChangeThroughProfile(): void
    {
        $client = static::createClient();
        $userId = $this->registerUser('role@example.com');
        $this->verifyUser($userId);

        $token = $this->login($client, 'role@example.com');

        $this->requestJson($client, 'PATCH', '/api/v1/profile', [
            'name' => 'Хочу быть админом',
            'role' => 'admin',
        ], $token);

        self::assertResponseStatusCodeSame(422);
        $data = $this->decode($client);
        self::assertSame('VALIDATION_FAILED', $data['code']);

        $errors = json_encode($data['errors'], \JSON_UNESCAPED_UNICODE);
        self::assertIsString($errors);
        self::assertStringContainsString('role', $errors);

        // Роль в базе осталась прежней.
        $this->requestJson($client, 'GET', '/api/v1/profile', [], $token);
        self::assertSame('sender', $this->decode($client)['role']);
    }

    #[Test]
    public function itForbidsProfileChangeForUnverifiedUser(): void
    {
        $this->registerUser('semi@example.com');

        /** @var UserAccountRepository $users */
        $users = self::getContainer()->get(UserAccountRepository::class);
        $account = $users->findByEmail('semi@example.com');
        self::assertNotNull($account);

        /** @var UpdateProfile $updateProfile */
        $updateProfile = self::getContainer()->get(UpdateProfile::class);

        $this->expectException(EmailNotVerified::class);

        $updateProfile($account->id, 'Новое имя', null, null, null);
    }
}
