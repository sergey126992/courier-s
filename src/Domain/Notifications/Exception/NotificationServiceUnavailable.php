<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Exception;

use App\Domain\Exception\DomainException;

/**
 * Сервис оповещений недоступен или выключен в конфигурации.
 *
 * Сетевой вызов не выполняется, если уведомления выключены; недоступность
 * после исчерпания повторов тоже приходит этим исключением. Наружу оно
 * отдаётся как 503 без текста сетевой ошибки: клиенту не нужны детали.
 */
final class NotificationServiceUnavailable extends DomainException
{
    public static function disabled(): self
    {
        return new self('Сервис оповещений выключен в конфигурации.', 'NOTIFICATION_SERVICE_UNAVAILABLE');
    }

    public static function unreachable(int $attempts): self
    {
        return new self(
            \sprintf('Сервис оповещений не ответил после %d попыток.', $attempts),
            'NOTIFICATION_SERVICE_UNAVAILABLE',
        );
    }

    public static function invalidResponse(): self
    {
        return new self('Сервис оповещений вернул неожиданный ответ.', 'NOTIFICATION_SERVICE_UNAVAILABLE');
    }
}
