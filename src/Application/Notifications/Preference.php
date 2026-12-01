<?php

declare(strict_types=1);

namespace App\Application\Notifications;

/**
 * Эффективная строка предпочтений, которую вернул сервис оповещений.
 *
 * `source` — `user` (сохранённая настройка), `default` (матрица по умолчанию)
 * или `empty`; набор каналов и типов событий задаёт сервис, монолит его
 * не дублирует (FR-NTF-451…452).
 */
final readonly class Preference
{
    /**
     * @param list<string> $channels
     */
    public function __construct(
        public string $eventType,
        public array $channels,
        public string $source,
        public ?QuietHours $quietHours = null,
        public ?string $locale = null,
    ) {
    }
}
