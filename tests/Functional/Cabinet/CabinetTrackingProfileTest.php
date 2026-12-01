<?php

declare(strict_types=1);

namespace App\Tests\Functional\Cabinet;

use App\Domain\Identity\Role;
use App\Tests\Support\IdentityScenarioTrait;
use App\Tests\Support\Order\OrderScenarioTrait;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Отслеживание заказа и профиль отправителя (пункт 32, фаза 3).
 */
final class CabinetTrackingProfileTest extends WebTestCase
{
    use IdentityScenarioTrait;
    use OrderScenarioTrait;

    #[Test]
    public function itShowsEmptyTrackingForNewOrder(): void
    {
        $client = static::createClient();
        $senderId = $this->signIn($client, 'tracking-empty@example.com');
        $this->zone('center');
        $order = $this->createOrder($senderId);

        $client->request('GET', '/cabinet/orders/'.$order->id().'/tracking');

        self::assertResponseIsSuccessful();
        $html = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Маршрут пока не начат', $html);
        self::assertStringContainsString('Отслеживание заказа', $html);
    }

    #[Test]
    public function itHidesAlienTracking(): void
    {
        $client = static::createClient();
        $ownerId = $this->actor('tracking-owner@example.com', Role::Sender);
        $this->signIn($client, 'tracking-alien@example.com');
        $this->zone('center');
        $order = $this->createOrder($ownerId);

        $client->request('GET', '/cabinet/orders/'.$order->id().'/tracking');

        self::assertResponseStatusCodeSame(404);
    }

    #[Test]
    public function itShowsProfileAndUpdatesName(): void
    {
        $client = static::createClient();
        $senderId = $this->signIn($client, 'profile-edit@example.com');

        $client->request('GET', '/cabinet/profile');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Данные профиля', (string) $client->getResponse()->getContent());

        $form = $client->getCrawler()->selectButton('Сохранить')->form();
        $form->setValues([
            'profile_form[name]' => 'Новое имя',
            'profile_form[phone]' => '+7 999 000-00-00',
            'profile_form[company]' => 'ООО Тест',
        ]);
        $client->submit($form);

        self::assertResponseRedirects('/cabinet/profile');
        self::assertSame('Новое имя', (string) $this->connection()->fetchOne(
            'SELECT name FROM users WHERE id = :id',
            ['id' => $senderId],
        ));
    }

    #[Test]
    public function itRejectsEmptyName(): void
    {
        $client = static::createClient();
        $this->signIn($client, 'profile-invalid@example.com');

        $client->request('GET', '/cabinet/profile');
        $form = $client->getCrawler()->selectButton('Сохранить')->form();
        $form->setValues(['profile_form[name]' => '']);
        $client->submit($form);

        self::assertContains((int) $client->getResponse()->getStatusCode(), [200, 422]);
        $body = (string) $client->getResponse()->getContent();
        self::assertTrue(
            str_contains($body, 'error.cabinet.name') || str_contains($body, 'Имя'),
            'Ошибка имени должна быть видна',
        );
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get(Connection::class);
        \assert($connection instanceof Connection);

        return $connection;
    }

    private function signIn(KernelBrowser $client, string $email): string
    {
        $userId = $this->actor($email, Role::Sender);

        $user = self::getContainer()->get('doctrine')->getManager()
            ->getRepository(\App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord::class)
            ->find($userId);
        self::assertNotNull($user);

        $client->loginUser($user);

        return $userId;
    }
}
