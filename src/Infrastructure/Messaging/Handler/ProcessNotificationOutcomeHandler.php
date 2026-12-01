<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging\Handler;

use App\Application\Messaging\Message\ProcessNotificationOutcome;
use App\Application\Notifications\RecordNotificationOutcome;
use Doctrine\DBAL\Connection;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Обработка исхода отправки уведомления (FR-NTF-212).
 *
 * Журнал входящих и проекция доставки пишутся в одной транзакции: повторная
 * доставка того же `message_id` не даёт второго эффекта.
 */
#[AsMessageHandler]
final readonly class ProcessNotificationOutcomeHandler
{
    public function __construct(
        private RecordNotificationOutcome $record,
        private Connection $connection,
    ) {
    }

    public function __invoke(ProcessNotificationOutcome $message): void
    {
        $this->connection->transactional(fn () => ($this->record)($message));
    }
}
