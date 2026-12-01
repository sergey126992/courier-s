<?php

declare(strict_types=1);

namespace App\Tests\Functional\Ui;

use App\Domain\Identity\Role;
use App\Infrastructure\Notifications\NotifierApiClient;
use App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord;
use App\Tests\Support\IdentityScenarioTrait;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Экран настроек уведомлений в кабинете и на панели диспетчера (пункт 37 плана).
 *
 * В тестовом окружении уведомления выключены, поэтому сетевых вызовов нет:
 * экран показывает предупреждение вместо формы. Сценарии с ответом сервиса
 * подменяют служебный клиент на MockHttpClient.
 */
final class NotificationPreferencesTest extends WebTestCase
{
    use IdentityScenarioTrait;

    #[Test]
    public function itRendersWarningOnDispatcherQueueWhenServiceIsUnavailable(): void
    {
        $client = static::createClient();
        $this->signIn($client, 'preferences-dispatcher@example.com', Role::Dispatcher);

        $client->request('GET', '/dispatcher/queue');

        self::assertResponseIsSuccessful();

        $html = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Настройки уведомлений', $html);
        self::assertStringContainsString('Сервис оповещений недоступен', $html);
        self::assertStringNotContainsString('data-live-action-param="save"', $html, 'Изменяющих действий без сервиса нет');
        self::assertStringNotContainsString('local-service-token', $html, 'Токен сервиса не попадает в разметку');
        self::assertStringNotContainsString('notifier-api', $html, 'Адрес сервиса не попадает в разметку');
    }

    #[Test]
    public function itShowsPreferencesInSenderProfileAndExplainsUnavailability(): void
    {
        $client = static::createClient();
        $this->signIn($client, 'preferences-sender@example.com', Role::Sender);

        $client->request('GET', '/cabinet/profile');

        self::assertResponseIsSuccessful();

        $html = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Настройки уведомлений', $html, 'US-14 доступен отправителю из профиля');
        self::assertStringContainsString('Сервис оповещений недоступен', $html);
        self::assertStringNotContainsString('data-live-action-param="save"', $html);
        self::assertStringNotContainsString('local-service-token', $html);
        self::assertStringNotContainsString('notifier-api', $html);
    }

    #[Test]
    public function itBuildsMatrixFromServiceResponse(): void
    {
        $client = static::createClient();
        $this->signIn($client, 'preferences-matrix@example.com', Role::Sender);

        $this->serviceRespondsWith(json_encode([
            'user_id' => 1,
            'preferences' => [
                ['event_type' => 'order.created', 'channels' => ['email'], 'source' => 'default', 'quiet_hours' => null, 'locale' => 'ru'],
                ['event_type' => 'order.assigned', 'channels' => ['email', 'push'], 'source' => 'user', 'quiet_hours' => null, 'locale' => 'ru'],
            ],
        ], \JSON_THROW_ON_ERROR));

        $client->request('GET', '/cabinet/profile');

        self::assertResponseIsSuccessful();

        $html = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Заказ создан', $html, 'Строки матрицы приходят из сервиса');
        self::assertStringContainsString('Курьер назначен', $html);
        self::assertStringContainsString('Push', $html, 'Каналы берутся из ответа сервиса');
        self::assertStringContainsString('data-live-action-param="save"', $html, 'При ответе сервиса сохранение доступно');
        self::assertStringNotContainsString('Типы событий не пришли', $html);
    }

    #[Test]
    public function itKeepsScreenReadableWhenServiceReturnsNoRows(): void
    {
        $client = static::createClient();
        $this->signIn($client, 'preferences-empty@example.com', Role::Sender);

        $this->serviceRespondsWith(json_encode(['user_id' => 1, 'preferences' => []], \JSON_THROW_ON_ERROR));

        $client->request('GET', '/cabinet/profile');

        self::assertResponseIsSuccessful();

        $html = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Типы событий не пришли', $html, 'Пустой ответ сервиса объясняется пользователю');
        self::assertStringContainsString('data-live-action-param="save"', $html, 'Сохранение остаётся доступным');
    }

    private function signIn(KernelBrowser $client, string $email, Role $role): void
    {
        $userId = $this->createUserWithRole($email, $role);

        $user = self::getContainer()->get('doctrine')->getManager()
            ->getRepository(UserRecord::class)
            ->find($userId);
        self::assertNotNull($user);

        $client->loginUser($user);
    }

    /**
     * Подменяет служебный клиент сервиса: вызовы идут в MockHttpClient.
     */
    private function serviceRespondsWith(string $body): void
    {
        $http = new MockHttpClient(
            static fn (string $method, string $url, array $options): MockResponse => new MockResponse($body, ['http_code' => 200]),
        );

        self::getContainer()->set(
            NotifierApiClient::class,
            new NotifierApiClient($http, 'test-token', 5.0, 0, true, new NullLogger()),
        );
    }
}
