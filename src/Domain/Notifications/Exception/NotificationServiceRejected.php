<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Exception;

use App\Domain\Exception\DomainException;

/**
 * Сервис оповещений отклонил запрос.
 *
 * Код причины (`PREFERENCE_INVALID_CHANNEL`, `PREFERENCE_CRITICAL_CHANNEL_REQUIRED`,
 * `TELEGRAM_CHANNEL_DISABLED` и другие) приходит из problem+json сервиса и
 * передаётся дальше без подмены: экран показывает текст по коду, а
 * problem+json-ответ повторяет тот же код.
 */
final class NotificationServiceRejected extends DomainException
{
    public static function forCode(string $code): self
    {
        return new self('Сервис оповещений отклонил запрос.', $code);
    }
}
