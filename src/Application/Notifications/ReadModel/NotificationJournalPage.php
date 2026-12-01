<?php

declare(strict_types=1);

namespace App\Application\Notifications\ReadModel;

/**
 * Страница журнала уведомлений: строки и курсор следующей страницы.
 *
 * Курсор непрозрачен для приложения: его выдаёт сервис и он же принимает его
 * обратно параметром запроса.
 */
final readonly class NotificationJournalPage
{
    /**
     * @param list<NotificationJournalEntry> $entries
     */
    public function __construct(
        public array $entries,
        public ?string $nextCursor = null,
    ) {
    }

    public function isEmpty(): bool
    {
        return [] === $this->entries;
    }
}
