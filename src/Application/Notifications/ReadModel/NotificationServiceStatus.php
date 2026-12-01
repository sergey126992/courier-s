<?php

declare(strict_types=1);

namespace App\Application\Notifications\ReadModel;

/**
 * Состояние сервиса оповещений для экрана администратора.
 *
 * Источник — `GET /health` сервиса: ответ 200 означает работу, любой другой
 * исход — недоступность. Адрес сервиса и текст ошибки наружу не передаются.
 */
final readonly class NotificationServiceStatus
{
    public const string OK = 'ok';

    public const string DEGRADED = 'degraded';

    public const string UNAVAILABLE = 'unavailable';

    public function __construct(
        public bool $available,
        public string $status,
        public ?string $errorCode = null,
    ) {
    }

    public static function unavailable(?string $errorCode = null): self
    {
        return new self(false, self::UNAVAILABLE, $errorCode);
    }
}
