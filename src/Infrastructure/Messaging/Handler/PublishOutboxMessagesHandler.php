<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging\Handler;

use App\Application\Messaging\Message\PublishOutboxMessages;
use App\Infrastructure\Notifications\OutboxPublisher;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;

/**
 * Обработчик команды публикации журнала (пункт 26 плана).
 *
 * Сбой отправки — временный: сообщение повторится по стратегии повторов.
 */
#[AsMessageHandler]
final readonly class PublishOutboxMessagesHandler
{
    public function __construct(
        private OutboxPublisher $publisher,
    ) {
    }

    public function __invoke(PublishOutboxMessages $message): void
    {
        try {
            $this->publisher->publishBatch();
        } catch (\Doctrine\DBAL\Exception $exception) {
            throw new RecoverableMessageHandlingException('Журнал недоступен, повторим публикацию.', 0, $exception);
        }
    }
}
