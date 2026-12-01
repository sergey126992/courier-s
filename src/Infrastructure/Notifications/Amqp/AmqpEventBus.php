<?php

declare(strict_types=1);

namespace App\Infrastructure\Notifications\Amqp;

use App\Application\Shared\Port\EventBus;
use App\Infrastructure\Notifications\NotificationSettings;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use Psr\Log\LoggerInterface;

/**
 * Публикация событий в RabbitMQ (FR-NTF-2xx, пункт 36 плана).
 *
 * Топология повторяет сервис оповещений: обмен типа topic, постоянная доставка,
 * `mandatory=true` — сообщение без маршрута возвращается брокером и считается
 * ошибкой публикации. Подтверждения включаются на канале: событие считается
 * отправленным только после `basic.ack`.
 *
 * Соединение открывается лениво, при обрыве переподключаемся с паузой из
 * конфигурации. Имена обмена и доменов маршрутизации приходят из конфигурации:
 * литералов в коде нет. Ошибки пробрасываются наверх: журнал оставляет строку
 * неопубликованной и повторяет её с нарастающей паузой.
 */
final class AmqpEventBus implements EventBus
{
    /** Тип обмена: ключ маршрутизации сопоставляется с шаблоном привязки очереди. */
    private const string EXCHANGE_KIND = 'topic';

    private ?AMQPStreamConnection $connection = null;

    private ?AMQPChannel $channel = null;

    public function __construct(
        private readonly NotificationSettings $settings,
        private readonly NotificationRouting $routing,
        private readonly EventMessageFactory $messages,
        private readonly AmqpConnectionFactory $connections,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param array<string, mixed> $envelope конверт события вместе с payload
     */
    public function publish(string $stream, array $envelope): void
    {
        $eventType = $envelope['event_type'] ?? '';
        // Неизвестный домен — ошибка маршрутизации: повторять публикацию бессмысленно.
        $routingKey = $this->routing->routingKey(\is_string($eventType) ? $eventType : '');
        $message = $this->messages->create($envelope);

        $attempts = max(1, $this->settings->reconnectAttempts);

        for ($attempt = 1;; ++$attempt) {
            try {
                $this->publishOnce($message, $routingKey);

                return;
            } catch (UnroutableEvent $exception) {
                $this->logger->error('Event has no route in the broker', [
                    'event_type' => $eventType,
                    'routing_key' => $routingKey,
                    'exchange' => $this->settings->exchange,
                ]);

                throw $exception;
            } catch (\Throwable $exception) {
                $this->disconnect();

                if ($attempt >= $attempts) {
                    $this->logger->error('Event publish to the broker failed', [
                        'event_type' => $eventType,
                        'routing_key' => $routingKey,
                        'exchange' => $this->settings->exchange,
                        'attempts' => $attempt,
                    ]);

                    throw new EventPublishFailed('Публикация события в брокер не удалась.', 0, $exception);
                }

                if ($this->settings->reconnectDelayMs > 0) {
                    usleep($this->settings->reconnectDelayMs * 1000);
                }
            }
        }
    }

    /**
     * Одна попытка публикации: подтверждение брокера и возврат без маршрута.
     */
    private function publishOnce(AMQPMessage $message, string $routingKey): void
    {
        $channel = $this->channel();

        $returned = null;
        $acked = false;
        $nacked = false;

        $channel->set_ack_handler(static function () use (&$acked): void {
            $acked = true;
        });
        $channel->set_nack_handler(static function () use (&$nacked): void {
            $nacked = true;
        });
        $channel->set_return_listener(static function (int $code, string $text, string $exchange, string $key, AMQPMessage $message) use (&$returned): void {
            $returned = $key;
        });

        $channel->basic_publish($message, $this->settings->exchange, $routingKey, true);
        $channel->wait_for_pending_acks_returns($this->settings->publishTimeout);

        if (null !== $returned) {
            throw new UnroutableEvent(\sprintf('У сообщения нет маршрута: ключ "%s" не привязан к очереди.', $returned));
        }

        if ($nacked) {
            throw new EventPublishFailed('Брокер отклонил публикацию (basic.nack).');
        }

        if (!$acked) {
            throw new EventPublishFailed('Брокер не подтвердил публикацию.');
        }
    }

    /**
     * Открытый канал в режиме подтверждений; обмен объявляется идемпотентно.
     */
    private function channel(): AMQPChannel
    {
        if (null !== $this->channel && $this->channel->is_open() && true === $this->connection?->isConnected()) {
            return $this->channel;
        }

        $this->disconnect();

        $this->connection = $this->connect();
        $channel = $this->connection->channel();
        // Обмен объявляется теми же аргументами, что у сервиса оповещений:
        // повторное объявление безопасно, а расхождение аргументов даст ошибку.
        $channel->exchange_declare($this->settings->exchange, self::EXCHANGE_KIND, false, true, false);
        $channel->confirm_select();

        return $this->channel = $channel;
    }

    private function connect(): AMQPStreamConnection
    {
        return $this->connections->connect($this->settings->amqpUrl, $this->settings->publishTimeout);
    }

    private function disconnect(): void
    {
        try {
            $this->channel?->close();
        } catch (\Throwable) {
            // Канал уже не отвечает: соединение всё равно закрывается ниже.
        }

        try {
            $this->connection?->close();
        } catch (\Throwable) {
            // Соединение разорвано: повторное закрытие не требуется.
        }

        $this->channel = null;
        $this->connection = null;
    }
}
