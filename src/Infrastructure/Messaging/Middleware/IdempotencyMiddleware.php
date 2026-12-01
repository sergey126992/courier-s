<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging\Middleware;

use App\Infrastructure\Outbox\InboxStore;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;

/**
 * Идемпотентность обработки входящих сообщений (FR-NTF-212).
 *
 * Проверяется только при обработке из очереди: сообщение, отправленное в
 * текущем процессе (sync), не считается доставленным повторно. Повтор с тем
 * же `message_id` до обработчика не доходит — второго эффекта не будет.
 */
final readonly class IdempotencyMiddleware implements MiddlewareInterface
{
    public function __construct(
        private InboxStore $inbox,
    ) {
    }

    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        if (null === $envelope->last(ReceivedStamp::class)) {
            return $stack->next()->handle($envelope, $stack);
        }

        $messageId = $this->messageId($envelope);

        if (null !== $messageId && $this->inbox->isProcessed($messageId)) {
            // Сообщение уже обработано: второго эффекта не будет.
            return $envelope;
        }

        return $stack->next()->handle($envelope, $stack);
    }

    /**
     * Идентификатор сообщения: публичное свойство `messageId` входящего события.
     */
    private function messageId(Envelope $envelope): ?string
    {
        $message = $envelope->getMessage();

        if (!$message instanceof \App\Application\Messaging\Message\ProcessNotificationOutcome) {
            return null;
        }

        return '' === trim($message->messageId) ? null : $message->messageId;
    }
}
