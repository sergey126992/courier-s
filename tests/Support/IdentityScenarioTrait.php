<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Application\Identity\ConfirmEmail;
use App\Application\Identity\Port\PasswordVerifier;
use App\Application\Identity\Port\UserAccountRepository;
use App\Application\Identity\RegisterSender;
use App\Domain\Identity\Role;
use App\Infrastructure\Mail\Identity\EmailVerificationMailer;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Подготовка пользователей в функциональных тестах.
 *
 * Данные создаются штатными сценариями приложения, поэтому тест проверяет
 * тот же путь, что и реальный запрос, а не обходит его прямыми вставками.
 */
trait IdentityScenarioTrait
{
    /**
     * @return string идентификатор созданного пользователя
     */
    private function registerUser(
        string $email = 'sender@example.com',
        string $password = 'password123',
        string $name = 'Иван Отправителев',
        ?string $phone = null,
        ?string $company = null,
    ): string {
        $registerSender = self::getContainer()->get(RegisterSender::class);

        return $registerSender($email, $password, $name, $phone, $company);
    }

    /**
     * Создаёт подтверждённого пользователя с нужной ролью.
     *
     * Регистрация через API всегда даёт отправителя, поэтому роли курьера,
     * диспетчера и администратора заводятся прямым вызовом порта хранения.
     */
    private function createUserWithRole(string $email, Role $role, string $password = 'password123'): string
    {
        /** @var UserAccountRepository $users */
        $users = self::getContainer()->get(UserAccountRepository::class);
        /** @var PasswordVerifier $passwords */
        $passwords = self::getContainer()->get(PasswordVerifier::class);

        $account = $users->create($email, $passwords->hash($password), 'Тест '.$role->value, $role);
        $users->markEmailVerified($account->id, new \DateTimeImmutable());

        return $account->id;
    }

    private function verifyUser(string $userId): void
    {
        $confirmEmail = self::getContainer()->get(ConfirmEmail::class);
        $confirmEmail($userId);
    }

    /**
     * Подписанная ссылка подтверждения — как в письме, но без чтения почты.
     *
     * @param string|null $expirationInterval интервал действия, null — без срока
     */
    private function verificationLink(string $userId, string $email, ?string $expirationInterval = 'PT24H'): string
    {
        $urlGenerator = self::getContainer()->get(UrlGeneratorInterface::class);
        $uriSigner = self::getContainer()->get(UriSigner::class);

        $url = $urlGenerator->generate(
            'api_auth_email_verify',
            ['id' => $userId, 'hash' => EmailVerificationMailer::hashFor($email)],
            UrlGeneratorInterface::ABSOLUTE_URL,
        );

        return null === $expirationInterval
            ? $uriSigner->sign($url)
            : $uriSigner->sign($url, new \DateInterval($expirationInterval));
    }

    /**
     * Неподписанная ссылка подтверждения: нужна, чтобы подписать её вручную
     * (например, с истёкшим сроком действия).
     */
    private function unsignedVerificationLink(string $userId, string $email): string
    {
        $urlGenerator = self::getContainer()->get(UrlGeneratorInterface::class);

        return $urlGenerator->generate(
            'api_auth_email_verify',
            ['id' => $userId, 'hash' => EmailVerificationMailer::hashFor($email)],
            UrlGeneratorInterface::ABSOLUTE_URL,
        );
    }

    /**
     * Запрос JSON: единый способ отправки тела в тестах.
     *
     * @param array<string, mixed> $payload
     */
    private function requestJson(KernelBrowser $client, string $method, string $uri, array $payload = [], ?string $token = null): void
    {
        $server = ['CONTENT_TYPE' => 'application/json'];

        if (null !== $token) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
        }

        $client->request($method, $uri, server: $server, content: json_encode($payload, \JSON_THROW_ON_ERROR));
    }

    /**
     * @return string токен доступа
     */
    private function login(KernelBrowser $client, string $email, string $password = 'password123'): string
    {
        $this->requestJson($client, 'POST', '/api/v1/auth/login', ['email' => $email, 'password' => $password]);

        $data = $this->decode($client);

        return (string) ($data['token'] ?? '');
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(KernelBrowser $client): array
    {
        $content = (string) $client->getResponse()->getContent();
        $data = json_decode($content, true, flags: \JSON_THROW_ON_ERROR);

        return \is_array($data) ? $data : [];
    }
}
