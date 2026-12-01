<?php

declare(strict_types=1);

namespace App\Infrastructure\Notifications;

use App\Application\Notifications\NotificationUser;
use App\Application\Notifications\Port\NotificationPreferences;
use App\Application\Notifications\Port\NotifierIdentifiers;
use App\Application\Notifications\Preference;
use App\Application\Notifications\PreferenceChange;
use App\Application\Notifications\PreferencesSnapshot;
use App\Application\Notifications\QuietHours;
use App\Domain\Notifications\Exception\NotificationServiceUnavailable;

/**
 * Предпочтения через служебный API сервиса оповещений.
 *
 * Монолит не хранит и не кэширует предпочтения: чтение и сохранение идут
 * в сервис. `user_id` — числовой псевдоидентификатор текущего пользователя,
 * роль передаётся параметром запроса; ни то, ни другое не приходит из формы
 * (FR-NTF-451…461).
 */
final readonly class PreferencesProxy implements NotificationPreferences
{
    private const string PATH = '/api/v1/preferences';

    public function __construct(
        private NotifierApiClient $api,
        private NotifierIdentifiers $identifiers,
    ) {
    }

    public function read(NotificationUser $user): PreferencesSnapshot
    {
        return $this->snapshot($this->api->request('GET', self::PATH, [
            'user_id' => $this->identifiers->forUser($user->uuid),
            'role' => $user->role->value,
        ]));
    }

    public function save(NotificationUser $user, array $changes): PreferencesSnapshot
    {
        return $this->snapshot($this->api->request('PATCH', self::PATH, [], [
            'user_id' => $this->identifiers->forUser($user->uuid),
            'role' => $user->role->value,
            'preferences' => array_map(static fn (PreferenceChange $change): array => $change->toArray(), $changes),
        ]));
    }

    /**
     * @param array<string, mixed> $body
     */
    private function snapshot(array $body): PreferencesSnapshot
    {
        $items = $body['preferences'] ?? null;

        if (!\is_array($items)) {
            throw NotificationServiceUnavailable::invalidResponse();
        }

        $preferences = [];

        foreach ($items as $item) {
            if (!\is_array($item) || !isset($item['event_type'])) {
                continue;
            }

            $quietHours = $item['quiet_hours'] ?? null;

            $preferences[] = new Preference(
                (string) $item['event_type'],
                $this->channels($item['channels'] ?? []),
                (string) ($item['source'] ?? 'default'),
                \is_array($quietHours) ? QuietHours::fromArray($quietHours) : null,
                isset($item['locale']) ? (string) $item['locale'] : null,
            );
        }

        return new PreferencesSnapshot($preferences);
    }

    /**
     * @return list<string>
     */
    private function channels(mixed $channels): array
    {
        if (!\is_array($channels)) {
            return [];
        }

        return array_values(array_map(static fn (mixed $channel): string => (string) $channel, $channels));
    }
}
