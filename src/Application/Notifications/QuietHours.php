<?php

declare(strict_types=1);

namespace App\Application\Notifications;

/**
 * Окно тихих часов строки предпочтений (FR-NTF-457…458).
 *
 * Значения формата `HH:MM` и идентификатор таймзоны проверяет сервис
 * оповещений: монолит правила окна не дублирует.
 */
final readonly class QuietHours
{
    public function __construct(
        public string $from,
        public string $to,
        public string $timezone,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) ($data['from'] ?? ''),
            (string) ($data['to'] ?? ''),
            (string) ($data['timezone'] ?? ''),
        );
    }

    /**
     * @return array{from: string, to: string, timezone: string}
     */
    public function toArray(): array
    {
        return ['from' => $this->from, 'to' => $this->to, 'timezone' => $this->timezone];
    }
}
