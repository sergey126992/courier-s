<?php

declare(strict_types=1);

namespace App\Tests\Integration\Notifications;

use App\Application\Identity\RegisterSender;
use App\Tests\Support\Dispatch\DispatchScenarioTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Регистрация отправляет `user.contact_changed` (пункт 36 плана).
 *
 * Событие пишется в журнал в той же транзакции, что и пользователь: сервис
 * оповещений узнаёт адрес получателя без ручной затравки.
 */
final class ContactChangedOnRegistrationTest extends KernelTestCase
{
    use DispatchScenarioTrait;

    #[Test]
    public function registrationEnqueuesContactChangedWithNumericUserId(): void
    {
        $register = self::getContainer()->get(RegisterSender::class);
        self::assertInstanceOf(RegisterSender::class, $register);

        $userId = $register('contact-event@example.com', 'password123', 'Контакт Событиеев');

        $connection = $this->dispatchEntityManager()->getConnection();
        $row = $connection->fetchAssociative(
            "SELECT event_type, event_version, payload, last_error FROM outbox_messages
             WHERE event_type = 'user.contact_changed'
             ORDER BY occurred_at DESC LIMIT 1",
        );

        self::assertIsArray($row, 'Регистрация пишет событие смены контактов в журнал.');
        self::assertSame(1, (int) $row['event_version']);
        self::assertNull($row['last_error']);

        /** @var array{aggregate_id: int, payload: array<string, mixed>} $envelope */
        $envelope = json_decode((string) $row['payload'], true, flags: \JSON_THROW_ON_ERROR);
        $notifierUserId = (int) $connection->fetchOne('SELECT notifier_id FROM users WHERE id = :id', ['id' => $userId]);

        self::assertSame($notifierUserId, $envelope['aggregate_id']);
        self::assertSame($notifierUserId, $envelope['payload']['user_id']);
        self::assertSame('contact-event@example.com', $envelope['payload']['email']);
    }
}
