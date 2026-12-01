<?php

declare(strict_types=1);

namespace App\Application\Notifications;

/**
 * Набор предпочтений получателя: ровно то, что вернул сервис.
 *
 * Каналы для экрана выводятся из данных (объединение каналов строк), а не
 * из отдельного перечня монолита; тихие часы экран показывает общим блоком.
 */
final readonly class PreferencesSnapshot
{
    /**
     * @param list<Preference> $preferences
     */
    public function __construct(public array $preferences)
    {
    }

    /**
     * @return list<string> каналы в порядке первого появления в данных сервиса
     */
    public function channels(): array
    {
        $channels = [];

        foreach ($this->preferences as $preference) {
            foreach ($preference->channels as $channel) {
                if (!\in_array($channel, $channels, true)) {
                    $channels[] = $channel;
                }
            }
        }

        return $channels;
    }

    public function quietHours(): ?QuietHours
    {
        foreach ($this->preferences as $preference) {
            if (null !== $preference->quietHours) {
                return $preference->quietHours;
            }
        }

        return null;
    }
}
