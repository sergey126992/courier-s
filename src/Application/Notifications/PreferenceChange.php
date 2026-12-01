<?php

declare(strict_types=1);

namespace App\Application\Notifications;

/**
 * Изменение одной строки предпочтений для `PATCH /api/v1/preferences`.
 *
 * `reset: true` возвращает строку к матрице по умолчанию; иначе передаются
 * каналы, окно тихих часов и локаль (FR-NTF-453).
 */
final readonly class PreferenceChange
{
    /**
     * @param list<string> $channels
     */
    public function __construct(
        public string $eventType,
        public array $channels = [],
        public ?QuietHours $quietHours = null,
        public ?string $locale = null,
        public bool $reset = false,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        if ($this->reset) {
            return ['event_type' => $this->eventType, 'reset' => true];
        }

        $payload = [
            'event_type' => $this->eventType,
            'channels' => $this->channels,
            // `null` снимает окно: иначе сохранённое значение осталось бы.
            'quiet_hours' => $this->quietHours?->toArray(),
        ];

        if (null !== $this->locale) {
            $payload['locale'] = $this->locale;
        }

        return $payload;
    }
}
