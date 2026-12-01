<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity;

use App\Application\Identity\Port\PasswordResetRepository;
use App\Application\Identity\RequestPasswordReset;
use App\Tests\Support\IdentityScenarioTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Восстановление пароля: запрос ссылки и установка нового пароля.
 */
final class PasswordResetTest extends WebTestCase
{
    use IdentityScenarioTrait;
    use MailerAssertionsTrait;

    private const string RAW_TOKEN = 'test-reset-token-0123456789abcdef0123456789abcdef';

    #[Test]
    public function itAnswersAcceptedForUnknownEmailWithoutSendingMail(): void
    {
        $client = static::createClient();

        $this->requestJson($client, 'POST', '/api/v1/auth/password/forgot', ['email' => 'nobody@example.com']);

        self::assertResponseStatusCodeSame(202);
        self::assertSame(['status' => 'accepted'], $this->decode($client));
        self::assertEmailCount(0);
    }

    #[Test]
    public function itSendsSignedLinkForExistingEmail(): void
    {
        $client = static::createClient();
        $this->registerUser('reset-mail@example.com');

        $this->requestJson($client, 'POST', '/api/v1/auth/password/forgot', ['email' => 'Reset-Mail@Example.com']);

        self::assertResponseStatusCodeSame(202);
        // Первое письмо — подтверждение регистрации, второе — восстановление пароля.
        self::assertEmailCount(2);

        $messages = self::getMailerMessages();
        $email = end($messages);
        self::assertNotFalse($email);
        self::assertSame('Восстановление пароля в курьерской службе', $email->getSubject());

        $body = (string) $email->getHtmlBody();
        self::assertStringContainsString('/password/reset/', $body);
        self::assertStringContainsString('_hash=', $body);
    }

    #[Test]
    public function itChangesPasswordAndRevokesIssuedTokens(): void
    {
        $client = static::createClient();
        $userId = $this->registerUser('reset-ok@example.com', 'password123');
        $this->verifyUser($userId);
        $oldToken = $this->login($client, 'reset-ok@example.com', 'password123');
        self::assertNotSame('', $oldToken);

        $this->issueResetToken($userId);

        $this->requestJson($client, 'POST', '/api/v1/auth/password/reset', [
            'token' => self::RAW_TOKEN,
            'password' => 'new-password-456',
            'passwordConfirm' => 'new-password-456',
        ]);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['status' => 'password_changed'], $this->decode($client));

        // Ранее выданный токен отозван: сменилась версия токенов пользователя.
        $this->requestJson($client, 'GET', '/api/v1/profile', [], $oldToken);
        self::assertResponseStatusCodeSame(401);

        // Старый пароль больше не работает.
        $this->requestJson($client, 'POST', '/api/v1/auth/login', [
            'email' => 'reset-ok@example.com',
            'password' => 'password123',
        ]);
        self::assertResponseStatusCodeSame(401);

        // Новый пароль работает.
        $newToken = $this->login($client, 'reset-ok@example.com', 'new-password-456');
        self::assertNotSame('', $newToken);
    }

    #[Test]
    public function itRejectsTokenThatWasAlreadyUsed(): void
    {
        $client = static::createClient();
        $userId = $this->registerUser('reset-twice@example.com');
        $this->issueResetToken($userId);

        $payload = [
            'token' => self::RAW_TOKEN,
            'password' => 'new-password-456',
            'passwordConfirm' => 'new-password-456',
        ];

        $this->requestJson($client, 'POST', '/api/v1/auth/password/reset', $payload);
        self::assertResponseStatusCodeSame(200);

        $this->requestJson($client, 'POST', '/api/v1/auth/password/reset', $payload);
        self::assertResponseStatusCodeSame(403);
        self::assertSame('INVALID_SIGNATURE', $this->decode($client)['code']);
    }

    #[Test]
    public function itRejectsExpiredToken(): void
    {
        $client = static::createClient();
        $userId = $this->registerUser('reset-expired@example.com');
        $this->issueResetToken($userId, '-1 hour');

        $this->requestJson($client, 'POST', '/api/v1/auth/password/reset', [
            'token' => self::RAW_TOKEN,
            'password' => 'new-password-456',
            'passwordConfirm' => 'new-password-456',
        ]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('INVALID_SIGNATURE', $this->decode($client)['code']);
    }

    #[Test]
    public function itRejectsWeakPassword(): void
    {
        $client = static::createClient();
        $userId = $this->registerUser('reset-weak@example.com');
        $this->issueResetToken($userId);

        $this->requestJson($client, 'POST', '/api/v1/auth/password/reset', [
            'token' => self::RAW_TOKEN,
            'password' => 'short',
            'passwordConfirm' => 'short',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('VALIDATION_FAILED', $this->decode($client)['code']);
    }

    #[Test]
    public function itRendersResetPageForSignedLink(): void
    {
        $client = static::createClient();
        $userId = $this->registerUser('reset-page@example.com');
        $this->issueResetToken($userId);

        $client->request('GET', $this->signedResetUrl());

        self::assertResponseStatusCodeSame(200);
        $content = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('reset_password_form', $content);
    }

    #[Test]
    public function itRejectsForgedLink(): void
    {
        $client = static::createClient();
        $userId = $this->registerUser('reset-forged@example.com');
        $this->issueResetToken($userId);

        $client->request('GET', str_replace('_hash=', '_hash=forged', $this->signedResetUrl()));

        self::assertResponseStatusCodeSame(403);
        self::assertSame('INVALID_SIGNATURE', $this->decode($client)['code']);
    }

    #[Test]
    public function itResetsPasswordThroughWebForm(): void
    {
        $client = static::createClient();
        $userId = $this->registerUser('reset-web@example.com', 'password123');
        $this->verifyUser($userId);
        $this->issueResetToken($userId);

        $url = $this->signedResetUrl();
        $crawler = $client->request('GET', $url);
        self::assertResponseStatusCodeSame(200);

        $form = $crawler->selectButton('Сохранить пароль')->form([
            'reset_password_form[plainPassword][first]' => 'web-password-123',
            'reset_password_form[plainPassword][second]' => 'web-password-123',
        ]);
        $client->submit($form);

        self::assertResponseRedirects('/login');

        $this->requestJson($client, 'POST', '/api/v1/auth/login', [
            'email' => 'reset-web@example.com',
            'password' => 'web-password-123',
        ]);
        self::assertResponseStatusCodeSame(200);
    }

    /**
     * Кладёт в хранилище токен восстановления с известным «сырым» значением.
     */
    private function issueResetToken(string $userId, string $expiresIn = '+1 hour'): void
    {
        $repository = self::getContainer()->get(PasswordResetRepository::class);
        self::assertInstanceOf(PasswordResetRepository::class, $repository);

        $repository->replaceForUser(
            $userId,
            RequestPasswordReset::hashToken(self::RAW_TOKEN),
            new \DateTimeImmutable($expiresIn),
        );
    }

    private function signedResetUrl(): string
    {
        $urlGenerator = self::getContainer()->get(UrlGeneratorInterface::class);
        $uriSigner = self::getContainer()->get(UriSigner::class);
        self::assertInstanceOf(UriSigner::class, $uriSigner);

        $url = $urlGenerator->generate(
            'app_password_reset',
            ['token' => self::RAW_TOKEN],
            UrlGeneratorInterface::ABSOLUTE_URL,
        );

        return $uriSigner->sign($url, new \DateTimeImmutable('+1 hour'));
    }
}
