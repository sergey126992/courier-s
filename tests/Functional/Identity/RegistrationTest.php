<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity;

use App\Application\Identity\ReadProfile;
use App\Tests\Support\IdentityScenarioTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Регистрация отправителя через API.
 */
final class RegistrationTest extends WebTestCase
{
    use IdentityScenarioTrait;
    use MailerAssertionsTrait;

    #[Test]
    public function itCreatesSenderAndSendsVerificationEmail(): void
    {
        $client = static::createClient();

        $this->requestJson($client, 'POST', '/api/v1/auth/register', [
            'email' => 'Sender.One@Example.com',
            'password' => 'password123',
            'passwordConfirm' => 'password123',
            'name' => 'Иван Отправителев',
            'phone' => '+7 999 000-11-22',
            'company' => 'ООО «Ромашка»',
        ]);

        self::assertResponseStatusCodeSame(201);
        self::assertResponseHeaderSame('Location', '/api/v1/profile');

        $data = $this->decode($client);
        self::assertSame('pending_verification', $data['status']);
        // Email хранится и возвращается в нижнем регистре.
        self::assertSame('sender.one@example.com', $data['email']);
        self::assertIsString($data['id']);

        /** @var ReadProfile $readProfile */
        $readProfile = self::getContainer()->get(ReadProfile::class);
        $profile = $readProfile($data['id']);

        self::assertSame('sender', $profile->role);
        self::assertFalse($profile->emailVerified);
        self::assertSame('+7 999 000-11-22', $profile->phone);
        self::assertSame('ООО «Ромашка»', $profile->company);

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertNotNull($email);
        self::assertSame('Подтверждение email в курьерской службе', $email->getSubject());
    }

    #[Test]
    public function itRejectsEmailThatIsAlreadyRegisteredInAnotherCase(): void
    {
        $client = static::createClient();
        $this->registerUser('taken@example.com');

        $this->requestJson($client, 'POST', '/api/v1/auth/register', [
            'email' => 'TAKEN@Example.com',
            'password' => 'password123',
            'passwordConfirm' => 'password123',
            'name' => 'Другой человек',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('EMAIL_ALREADY_REGISTERED', $this->decode($client)['code']);
    }

    #[Test]
    public function itRejectsShortPassword(): void
    {
        $client = static::createClient();

        $this->requestJson($client, 'POST', '/api/v1/auth/register', [
            'email' => 'short@example.com',
            'password' => 'short',
            'passwordConfirm' => 'short',
            'name' => 'Короткий пароль',
        ]);

        self::assertResponseStatusCodeSame(422);
        $data = $this->decode($client);
        self::assertSame('VALIDATION_FAILED', $data['code']);
        self::assertContains('password', $this->errorFields($data));
    }

    #[Test]
    public function itRejectsPasswordMismatch(): void
    {
        $client = static::createClient();

        $this->requestJson($client, 'POST', '/api/v1/auth/register', [
            'email' => 'mismatch@example.com',
            'password' => 'password123',
            'passwordConfirm' => 'password124',
            'name' => 'Разные пароли',
        ]);

        self::assertResponseStatusCodeSame(422);
        $data = $this->decode($client);
        self::assertSame('VALIDATION_FAILED', $data['code']);
        self::assertContains('passwordConfirm', $this->errorFields($data));
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return list<string>
     */
    private function errorFields(array $data): array
    {
        $errors = $data['errors'] ?? [];
        self::assertIsArray($errors);

        $fields = [];

        foreach ($errors as $error) {
            if (\is_array($error) && isset($error['field']) && \is_string($error['field'])) {
                $fields[] = $error['field'];
            }
        }

        return $fields;
    }
}
