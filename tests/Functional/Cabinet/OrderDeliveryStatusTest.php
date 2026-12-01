<?php

declare(strict_types=1);

namespace App\Tests\Functional\Cabinet;

use App\Application\Messaging\Message\ProcessNotificationOutcome;
use App\Application\Notifications\Port\NotifierIdentifiers;
use App\Application\Notifications\RecordNotificationOutcome;
use App\Domain\Identity\Role;
use App\Tests\Support\IdentityScenarioTrait;
use App\Tests\Support\Order\OrderScenarioTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Статус доставки уведомления в карточке заказа (пункт 36 плана).
 *
 * Данные приходят из проекции через read-модель: канал, статус и время
 * печатаются переводами, пока за недоставленного уведомления нет — подсказка.
 */
final class OrderDeliveryStatusTest extends WebTestCase
{
    use IdentityScenarioTrait;
    use OrderScenarioTrait;

    #[Test]
    public function cardShowsLatestDeliveryFromProjection(): void
    {
        $client = static::createClient();
        $senderId = $this->signIn($client, 'delivery-card@example.com');
        $this->zone('center');
        $order = $this->createOrder($senderId);

        $this->recordOutcome($order->id(), 'sent');

        $client->request('GET', '/cabinet/orders/'.$order->id());

        self::assertResponseIsSuccessful();
        $html = (string) $client->getResponse()->getContent();

        self::assertStringContainsString('Доставка уведомления', $html);
        self::assertStringContainsString('Отправлено', $html);
        self::assertStringContainsString('Email', $html);
    }

    #[Test]
    public function cardShowsFailedDeliveryWithReason(): void
    {
        $client = static::createClient();
        $senderId = $this->signIn($client, 'delivery-card-failed@example.com');
        $this->zone('center');
        $order = $this->createOrder($senderId);

        $this->recordOutcome($order->id(), 'failed', 'SMTP_TIMEOUT');

        $client->request('GET', '/cabinet/orders/'.$order->id());

        self::assertResponseIsSuccessful();
        $html = (string) $client->getResponse()->getContent();

        self::assertStringContainsString('Ошибка', $html);
        self::assertStringContainsString('SMTP_TIMEOUT', $html);
    }

    #[Test]
    public function cardExplainsThatNothingWasSentYet(): void
    {
        $client = static::createClient();
        $senderId = $this->signIn($client, 'delivery-card-empty@example.com');
        $this->zone('center');
        $order = $this->createOrder($senderId);

        $client->request('GET', '/cabinet/orders/'.$order->id());

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Уведомления по заказу ещё не отправлялись', (string) $client->getResponse()->getContent());
    }

    private function recordOutcome(string $orderId, string $status, ?string $errorCode = null): void
    {
        $identifiers = self::getContainer()->get('app.test.notifier_identifiers');
        self::assertInstanceOf(NotifierIdentifiers::class, $identifiers);
        $record = self::getContainer()->get('app.test.record_notification_outcome');
        self::assertInstanceOf(RecordNotificationOutcome::class, $record);

        ($record)(new ProcessNotificationOutcome(
            messageId: \Symfony\Component\Uid\Uuid::v7()->toRfc4122(),
            status: $status,
            notificationId: '900',
            orderNotifierId: $identifiers->forOrder($orderId),
            recipientId: 3,
            channel: 'email',
            attempt: 1,
            errorCode: $errorCode,
            occurredAt: '2026-11-23T19:00:00+03:00',
        ));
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
}
