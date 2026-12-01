<?php

declare(strict_types=1);

namespace App\Application\Notifications\ReadModel;

/**
 * Параметры страницы журнала уведомлений (US-15, пункт 37 плана).
 *
 * Набор фильтров повторяет контракт сервиса оповещений
 * (`GET /api/v1/notifications`, спецификация `courier-notifier/docs/api/openapi.yaml`):
 * статус, канал и непрозрачный курсор. Своей модели журнала у приложения нет.
 */
final readonly class NotificationJournalQuery
{
    /**
     * Значения фильтра `status` из контракта сервиса.
     */
    public const array STATUSES = ['created', 'queued', 'sent', 'error', 'failed'];

    /**
     * Каналы доставки, которые знает сервис.
     */
    public const array CHANNELS = ['email', 'push', 'telegram'];

    /**
     * Размер страницы журнала: одна страница — один вызов сервиса.
     */
    public const int DEFAULT_LIMIT = 20;

    public function __construct(
        public ?string $status = null,
        public ?string $channel = null,
        public ?string $cursor = null,
        public int $limit = self::DEFAULT_LIMIT,
    ) {
    }

    /**
     * Фильтры приходят из адресной строки: значения вне контракта сервиса
     * отбрасываются, чтобы страница не отправляла заведомо неверный запрос.
     */
    public static function fromStrings(mixed $status, mixed $channel, mixed $cursor): self
    {
        return new self(
            self::allowed($status, self::STATUSES),
            self::allowed($channel, self::CHANNELS),
            \is_string($cursor) && '' !== $cursor ? $cursor : null,
        );
    }

    /**
     * @param list<string> $allowed
     */
    private static function allowed(mixed $value, array $allowed): ?string
    {
        return \is_string($value) && \in_array($value, $allowed, true) ? $value : null;
    }
}
