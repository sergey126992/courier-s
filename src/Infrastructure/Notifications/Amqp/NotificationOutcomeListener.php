<?php

declare(strict_types=1);

namespace App\Infrastructure\Notifications\Amqp;

use App\Infrastructure\Notifications\NotificationSettings;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Exception\AMQPTimeoutException;
use PhpAmqpLib\Message\AMQPMessage;
use PhpAmqpLib\Wire\AMQPTable;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Потребитель обратных событий сервиса оповещений (FR-NTF-212).
 *
 * Очередь durable, привязана к обмену шаблоном `notifications.#`; имена приходят
 * из конфигурации `courier.notifications.outcomes.*`. Порядок обработки:
 * неизвестный тип/версия или битое тело — структурированный лог и `ack`
 * (поток не блокируется); ошибка постановки в Messenger — `nack` без `requeue`,
 * сообщение уходит в обмен отказов. Остановка по SIGTERM/SIGINT — graceful:
 * текущее сообщение доводится до подтверждения, затем канал и соединение
 * закрываются.
 */
final class NotificationOutcomeListener
{
    private const string EXCHANGE_KIND = 'topic';

    private const float WAIT_TIMEOUT = 1.0;

    private bool $stopped = false;

    private ?string $consumerTag = null;

    public function __construct(
        private readonly NotificationSettings $settings,
        private readonly AmqpConnectionFactory $connections,
        private readonly NotificationOutcomeMapper $mapper,
        private readonly MessageBusInterface $bus,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Читает очередь и возвращает число обработанных сообщений.
     *
     * @param int $limit 0 — до остановки по сигналу
     */
    public function consume(int $limit = 0): int
    {
        $this->stopOnSignals();
        $connection = $this->connections->connect($this->settings->amqpUrl, $this->settings->publishTimeout);
        $processed = 0;

        try {
            $channel = $connection->channel();
            $this->declareTopology($channel);
            $this->consumerTag = $channel->basic_consume(
                $this->settings->outcomesQueue,
                '',
                false,
                false,
                false,
                false,
                function (AMQPMessage $message) use (&$processed): void {
                    $this->handle($message);
                    ++$processed;
                },
            );

            $this->logger->info('Notification outcome consumer started', ['queue' => $this->settings->outcomesQueue]);

            while (!$this->stopped && (0 === $limit || $processed < $limit) && $channel->is_consuming()) {
                try {
                    $channel->wait(null, false, self::WAIT_TIMEOUT);
                } catch (AMQPTimeoutException) {
                    // Тишина в очереди: проверяем флаг остановки и продолжаем.
                }
            }

            $this->logger->info('Notification outcome consumer stopping', ['processed' => $processed]);
            $this->close($channel, $connection);
        } catch (\Throwable $exception) {
            $this->logger->error('Notification outcome consumer failed', ['error_code' => 'NOTIFICATION_OUTCOME_CONSUMER_FAILED', 'error' => $exception::class]);
            $this->close($channel ?? null, $connection);

            throw $exception;
        }

        return $processed;
    }

    /**
     * Закрытие канала и соединения: сбой закрытия не скрывает результат.
     */
    private function close(?AMQPChannel $channel, \PhpAmqpLib\Connection\AMQPStreamConnection $connection): void
    {
        // Остановка не ждёт рукопожатия закрытия: подтверждения уже получены,
        // потребитель снимается без ответа, сокет закрывается сразу. Иначе
        // остановка упирается в таймаут compose и контейнер получает SIGKILL.
        if (null !== $channel && null !== $this->consumerTag) {
            try {
                $channel->basic_cancel($this->consumerTag, true);
            } catch (\Throwable) {
                // Канал мог закрыться сам.
            }
        }

        try {
            $connection->getIO()->close();
        } catch (\Throwable) {
            // Соединение уже разорвано: повторное закрытие не требуется.
        }
    }

    /**
     * Обмен, очередь с переходом в отказы и привязка — идемпотентно.
     */
    private function declareTopology(AMQPChannel $channel): void
    {
        $channel->exchange_declare($this->settings->outcomesExchange, self::EXCHANGE_KIND, false, true, false);
        $channel->exchange_declare($this->settings->deadLetterExchange, self::EXCHANGE_KIND, false, true, false);
        $channel->queue_declare(
            $this->settings->outcomesQueue,
            false,
            true,
            false,
            false,
            false,
            new AMQPTable([
                'x-dead-letter-exchange' => $this->settings->deadLetterExchange,
                'x-dead-letter-routing-key' => $this->settings->outcomesQueue,
            ]),
        );
        $channel->queue_bind($this->settings->outcomesQueue, $this->settings->outcomesExchange, $this->settings->outcomesBinding);
        $channel->basic_qos(0, $this->settings->outcomesPrefetch, false);
    }

    private function handle(AMQPMessage $message): void
    {
        try {
            $outcome = $this->mapper->map($message->getBody());
        } catch (NotificationOutcomeRejected $rejected) {
            // Плохое сообщение не блокирует поток: подтверждаем и пишем код причины.
            $this->logger->warning('Notification outcome rejected', [
                'error_code' => $rejected->errorCode,
                'event_type' => $rejected->eventType,
            ]);
            $message->ack();

            return;
        }

        try {
            $this->bus->dispatch($outcome);
            $message->ack();
        } catch (\Throwable $exception) {
            $this->logger->error('Notification outcome could not be dispatched', [
                'error_code' => 'NOTIFICATION_OUTCOME_DISPATCH_FAILED',
                'error' => $exception::class,
            ]);
            // Без requeue: сообщение уходит в обмен отказов, поток продолжается.
            $message->nack(false);
        }
    }

    /**
     * Мягкая остановка: обработчик доводит текущее сообщение до подтверждения.
     */
    private function stopOnSignals(): void
    {
        if (!\function_exists('pcntl_async_signals')) {
            return;
        }

        pcntl_async_signals(true);
        $stop = function (): void {
            $this->stopped = true;
        };
        pcntl_signal(\SIGTERM, $stop);
        pcntl_signal(\SIGINT, $stop);
    }
}
