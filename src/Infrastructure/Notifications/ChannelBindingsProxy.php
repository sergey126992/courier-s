<?php

declare(strict_types=1);

namespace App\Infrastructure\Notifications;

use App\Application\Notifications\ChannelBinding;
use App\Application\Notifications\NotificationUser;
use App\Application\Notifications\Port\NotificationChannelBindings;
use App\Application\Notifications\Port\NotifierIdentifiers;
use App\Application\Notifications\TelegramBindingLink;
use App\Domain\Notifications\Exception\NotificationServiceUnavailable;

/**
 * Привязки каналов через служебный API сервиса оповещений.
 *
 * Домена привязки в монолите нет: экран читает статус и выпускает
 * одноразовый deep-link, подтверждение выполняет бот (FR-NTF-419…421).
 */
final readonly class ChannelBindingsProxy implements NotificationChannelBindings
{
    private const string PATH = '/api/v1/channel-bindings';

    public function __construct(
        private NotifierApiClient $api,
        private NotifierIdentifiers $identifiers,
    ) {
    }

    public function read(NotificationUser $user): array
    {
        $body = $this->api->request('GET', self::PATH, [
            'user_id' => $this->identifiers->forUser($user->uuid),
        ]);

        $items = $body['bindings'] ?? null;

        if (!\is_array($items)) {
            throw NotificationServiceUnavailable::invalidResponse();
        }

        $bindings = [];

        foreach ($items as $item) {
            if (!\is_array($item) || !isset($item['channel'], $item['status'])) {
                continue;
            }

            $bindings[] = new ChannelBinding(
                (string) $item['channel'],
                (string) $item['status'],
                isset($item['verified_at']) ? (string) $item['verified_at'] : null,
                isset($item['revoked_at']) ? (string) $item['revoked_at'] : null,
            );
        }

        return $bindings;
    }

    public function startTelegram(NotificationUser $user): TelegramBindingLink
    {
        $body = $this->api->request('POST', self::PATH.'/telegram/start', [], [
            'user_id' => $this->identifiers->forUser($user->uuid),
        ]);

        if (!isset($body['deep_link'])) {
            throw NotificationServiceUnavailable::invalidResponse();
        }

        return new TelegramBindingLink(
            (string) $body['deep_link'],
            (string) ($body['expires_at'] ?? ''),
            (string) ($body['status'] ?? 'pending'),
        );
    }
}
