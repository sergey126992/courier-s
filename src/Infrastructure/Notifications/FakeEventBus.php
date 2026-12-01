<?php

declare(strict_types=1);

namespace App\Infrastructure\Notifications;

use App\Application\Shared\Port\EventBus;

/**
 * Заглушка шины событий.
 *
 * Используется, когда уведомления выключены (`courier.notifications.enabled`):
 * публикация в реальную шину (RabbitMQ через php-amqplib) не выполняется.
 * Отправленные конверты хранятся в памяти процесса — этого достаточно
 * тестам и проверке контрактов.
 */
final class FakeEventBus implements EventBus
{
    /**
     * @var list<array{stream: string, envelope: array<string, mixed>}>
     */
    private array $published = [];

    public function publish(string $stream, array $envelope): void
    {
        $this->published[] = ['stream' => $stream, 'envelope' => $envelope];
    }

    /**
     * @return list<array{stream: string, envelope: array<string, mixed>}>
     */
    public function published(): array
    {
        return $this->published;
    }

    public function clear(): void
    {
        $this->published = [];
    }
}
