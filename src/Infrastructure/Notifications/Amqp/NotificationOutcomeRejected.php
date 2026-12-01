<?php

declare(strict_types=1);

namespace App\Infrastructure\Notifications\Amqp;

/**
 * Обратное событие нельзя превратить в сообщение обработчика.
 *
 * Код причины — технический (`EVENT_CONTRACT_UNKNOWN`, `EVENT_CONTRACT_INVALID`,
 * `EVENT_BODY_INVALID`), значения полей в него не попадают. Потребитель
 * подтверждает такое сообщение, чтобы поток не останавливался.
 */
final class NotificationOutcomeRejected extends \RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        public readonly ?string $eventType,
    ) {
        parent::__construct('Обратное событие отклонено: '.$errorCode);
    }
}
