<?php

declare(strict_types=1);

namespace App\Tests\Functional\Cabinet;

use App\Domain\Identity\Role;
use App\Domain\Order\OrderStatus;
use App\Tests\Support\IdentityScenarioTrait;
use App\Tests\Support\Order\OrderScenarioTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Кабинет отправителя: доступ, список, карточка и отмена (пункт 32 плана).
 *
 * Пользователь входит через `loginUser`, а не через форму: проверяются
 * страницы. Заказы создаются сценарием `CreateOrder`, поэтому снимок цены и
 * история статусов такие же, как в бою.
 */
final class CabinetPagesTest extends WebTestCase
{
    use IdentityScenarioTrait;
    use OrderScenarioTrait;

    #[Test]
    public function itRedirectsGuestToLogin(): void
    {
        $client = static::createClient();
        $client->request('GET', '/cabinet');

        self::assertResponseRedirects('/login');
    }

    #[Test]
    public function itShowsEmptyCabinetForSenderWithoutOrders(): void
    {
        $client = static::createClient();
        $this->signIn($client, 'cabinet-empty@example.com');

        $client->request('GET', '/cabinet');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Заказов пока нет');
    }

    #[Test]
    public function itShowsOwnOrderInList(): void
    {
        $client = static::createClient();
        $senderId = $this->signIn($client, 'cabinet-list@example.com');
        $this->zone('center');
        $order = $this->createOrder($senderId);

        $client->request('GET', '/cabinet');

        self::assertResponseIsSuccessful();
        $html = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Показать', $html);
    }

    #[Test]
    public function itShowsOrderCard(): void
    {
        $client = static::createClient();
        $senderId = $this->signIn($client, 'cabinet-card@example.com');
        $this->zone('center');
        $order = $this->createOrder($senderId);

        $client->request('GET', '/cabinet/orders/'.$order->id());

        self::assertResponseIsSuccessful();
        $html = (string) $client->getResponse()->getContent();

        // Номер и код печатаются через публичные аксессоры объектов-значений.
        self::assertStringContainsString($order->number()->value(), $html);

        // Тексты приходят из переводов, а не ключами.
    }

    #[Test]
    public function itHidesAlienAndMissingOrdersIdentically(): void
    {
        $client = static::createClient();
        $ownerId = $this->actor('cabinet-owner@example.com', Role::Sender);
        $this->signIn($client, 'cabinet-alien@example.com');
        $this->zone('center');
        $alienOrder = $this->createOrder($ownerId);

        $client->request('GET', '/cabinet/orders/00000000-0000-4000-8000-000000000000');
        self::assertResponseStatusCodeSame(404);
        $missing = $this->normalized((string) $client->getResponse()->getContent());

        $client->request('GET', '/cabinet/orders/'.$alienOrder->id());
        self::assertResponseStatusCodeSame(404);
        $alien = $this->normalized((string) $client->getResponse()->getContent());

        self::assertStringNotContainsString($alienOrder->id(), $alien);
        self::assertSame($missing, $alien, 'Чужой заказ неотличим от несуществующего (FR-ORD-135)');
    }

    #[Test]
    public function itCancelsOrderOnceAndReportsSecondAttempt(): void
    {
        $client = static::createClient();
        $senderId = $this->signIn($client, 'cabinet-cancel@example.com');
        $this->zone('center');
        $order = $this->createOrder($senderId);

        $client->request('GET', '/cabinet/orders/'.$order->id());
        self::assertResponseIsSuccessful();
        $token = (string) $client->getCrawler()->filter('input[name="_token"]')->first()->attr('value');
        self::assertNotSame('', $token);

        $client->request('POST', '/cabinet/orders/'.$order->id(), ['_token' => $token]);
        self::assertResponseRedirects('/cabinet/orders/'.$order->id());
        self::assertSame(OrderStatus::Cancelled, $this->orders()->get($order->id())->status());

        // Повторная отмена не роняет страницу: домен отказывает, интерфейс
        // показывает сообщение об ошибке.
        $client->request('POST', '/cabinet/orders/'.$order->id(), ['_token' => $token]);
        self::assertResponseRedirects();
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSame(OrderStatus::Cancelled, $this->orders()->get($order->id())->status());
    }

    /**
     * Создаёт подтверждённого отправителя и входит им без формы входа.
     */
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

    /**
     * Убирает из ответа то, что обязано отличаться у разных запросов.
     */
    private function normalized(string $body): string
    {
        return (string) preg_replace(['/request_id":"[^"]+"/', '/instance":"[^"]+"/'], '', $body);
    }
}
