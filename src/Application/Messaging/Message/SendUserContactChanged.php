<?php

declare(strict_types=1);

namespace App\Application\Messaging\Message;

/**
 * Уведомление об изменении контактных данных пользователя.
 *
 * Заготовка: реальная отправка появится вместе с сервисом оповещений
 * (пункт 35/36); контракт сообщения уже зафиксирован.
 */
final readonly class SendUserContactChanged
{
    public function __construct(
        public string $userId,
        public string $email,
    ) {
    }
}
