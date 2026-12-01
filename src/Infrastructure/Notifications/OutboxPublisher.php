<?php

declare(strict_types=1);

namespace App\Infrastructure\Notifications;

use App\Application\Outbox\Port\ContractChecker;
use App\Application\Outbox\Port\OutboxStore;
use App\Application\Shared\Port\Clock;
use App\Application\Shared\Port\EventBus;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\Lock\LockFactory;

/**
 * Публикатор журнала исходящих событий (FR-NTF-202).
 *
 * Одна пачка — одна транзакция с `SKIP LOCKED`: второй публикатор не возьмёт
 * те же строки, а блокировка не даст двум воркерам работать одновременно.
 * Контракт события проверяется до отправки: битый конверт остаётся в журнале
 * с кодом ошибки и попытками, а не теряется.
 */
final readonly class OutboxPublisher
{
    public function __construct(
        private Connection $connection,
        private OutboxStore $store,
        private ContractChecker $contracts,
        private EventBus $bus,
        private LockFactory $locks,
        private Clock $clock,
        private LoggerInterface $logger,
        private int $batchSize,
        private int $maxAttempts,
        private int $retryBackoffSeconds,
    ) {
    }

    /**
     * @return int сколько событий обработано
     */
    public function publishBatch(): int
    {
        $lock = $this->locks->createLock('courier.outbox.publish', 30.0);

        if (!$lock->acquire()) {
            // Второй публикатор не дублирует работу первого.
            return 0;
        }

        try {
            return $this->connection->transactional(fn (): int => $this->publishClaimed());
        } finally {
            $lock->release();
        }
    }

    private function publishClaimed(): int
    {
        $messages = $this->store->claimBatch($this->batchSize);
        $published = 0;

        foreach ($messages as $message) {
            $envelope = $message['payload'];
            $error = $this->contracts->check($message['event_type'], $envelope);

            if (null !== $error) {
                $this->store->markFailed($message['id'], $error, $message['attempts'] + 1, $this->nextAttemptAt($message['attempts']));
                $this->logger->warning('Outbox event rejected by contract', [
                    'message_id' => $message['id'],
                    'event_type' => $message['event_type'],
                    'error_code' => $error,
                    'attempts' => $message['attempts'] + 1,
                    'correlation_id' => $message['correlation_id'],
                ]);

                continue;
            }

            $stream = (string) ($envelope['stream'] ?? 'events.orders');

            try {
                $this->bus->publish($stream, $envelope);
            } catch (\Throwable $exception) {
                // Сбой шины не теряет событие: ошибка не выходит из транзакции,
                // иначе отметка откатилась бы вместе с ней. Строка остаётся
                // в журнале и повторится с нарастающей паузой.
                $this->store->markFailed($message['id'], 'EVENT_PUBLISH_FAILED', $message['attempts'] + 1, $this->nextAttemptAt($message['attempts']));
                $this->logger->warning('Outbox event publish failed', [
                    'message_id' => $message['id'],
                    'event_type' => $message['event_type'],
                    'stream' => $stream,
                    'attempts' => $message['attempts'] + 1,
                    'correlation_id' => $message['correlation_id'],
                    'error' => $exception::class,
                ]);

                continue;
            }

            $this->store->markPublished($message['id']);
            ++$published;
        }

        return $published;
    }

    /**
     * Экспоненциальный backoff с потолком по числу попыток.
     */
    private function nextAttemptAt(int $attempts): \DateTimeImmutable
    {
        $delay = min($this->maxAttempts, $attempts + 1) * $this->retryBackoffSeconds;

        return $this->clock->now()->modify(\sprintf('+%d seconds', max(1, $delay)));
    }
}
