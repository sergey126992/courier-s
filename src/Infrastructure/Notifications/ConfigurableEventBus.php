<?php

declare(strict_types=1);

namespace App\Infrastructure\Notifications;

use App\Application\Shared\Port\EventBus;
use App\Infrastructure\Notifications\Amqp\AmqpEventBus;

/**
 * Шина событий, выбранная конфигурацией `courier.notifications.enabled`.
 *
 * Включённые уведомления публикуют в RabbitMQ, выключенные — в заглушку:
 * тесты и dev без профиля не ходят в сеть. Переключатель живёт в конфигурации
 * сервисов, а не в коде: имена классов и адрес брокера заданы там же.
 *
 * Публикация в брокер ленива: соединение открывается при первом событии,
 * поэтому выключенный брокер не мешает запуску приложения.
 */
final readonly class ConfigurableEventBus implements EventBus
{
    public function __construct(
        private bool $enabled,
        private AmqpEventBus $broker,
        private FakeEventBus $stub,
    ) {
    }

    /**
     * @param array<string, mixed> $envelope конверт события вместе с payload
     */
    public function publish(string $stream, array $envelope): void
    {
        if ($this->enabled) {
            $this->broker->publish($stream, $envelope);

            return;
        }

        $this->stub->publish($stream, $envelope);
    }
}
