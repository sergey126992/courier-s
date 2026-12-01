<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging\Handler;

use App\Application\Messaging\Message\SendUserContactChanged;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Заготовка уведомления об изменении контактов (пункт 35/36).
 *
 * Сообщение с пустым адресом считается «отравленным»: повторять его бессмысленно,
 * поэтому оно уходит в очередь неудачных без повторов.
 */
#[AsMessageHandler]
final readonly class SendUserContactChangedHandler
{
    public function __construct(
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(SendUserContactChanged $message): void
    {
        if ('' === trim($message->email)) {
            throw new \Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException('У пользователя нет адреса: уведомление отправить невозможно.');
        }

        $this->logger->info('User contact changed notification queued', [
            'user_id' => $message->userId,
            'email' => $message->email,
        ]);
    }
}
