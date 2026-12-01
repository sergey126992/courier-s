<?php

declare(strict_types=1);

namespace App\Presentation\Twig\Component;

use App\Application\Notifications\NotificationUser;
use App\Application\Notifications\Port\CurrentNotificationUser;
use App\Application\Notifications\Port\NotificationChannelBindings;
use App\Application\Notifications\Port\NotificationPreferences as NotificationPreferencesPort;
use App\Application\Notifications\Preference;
use App\Application\Notifications\PreferenceChange;
use App\Application\Notifications\PreferencesSnapshot;
use App\Application\Notifications\QuietHours;
use App\Domain\Notifications\Exception\NotificationServiceRejected;
use App\Domain\Notifications\Exception\NotificationServiceUnavailable;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Настройки уведомлений (US-14, пункт 37 плана).
 *
 * Источник истины — сервис оповещений: компонент читает и сохраняет набор
 * предпочтений через порт, а матрицу каналов и типов событий получает из
 * данных сервиса. Правил доставки, критичности и окна тишины он не знает:
 * отказы сервиса показываются по коду, а при недоступности экран остаётся
 * читаемым и не роняет страницу.
 */
#[AsLiveComponent('NotificationPreferences', template: 'components/notification_preferences.html.twig')]
final class NotificationPreferences
{
    use DefaultActionTrait;

    /**
     * Строки матрицы: тип события и отметки каналов из ответа сервиса.
     *
     * @var list<array{event_type: string, channels: array<string, bool>, source: string}>
     */
    #[LiveProp]
    public array $rows = [];

    #[LiveProp]
    public bool $quietEnabled = false;

    #[LiveProp]
    public string $quietFrom = '';

    #[LiveProp]
    public string $quietTo = '';

    #[LiveProp]
    public string $quietTimezone = '';

    /**
     * Сервис ответил и экран можно менять. Иначе показывается предупреждение.
     */
    #[LiveProp]
    public bool $available = false;

    #[LiveProp]
    public ?string $deepLink = null;

    #[LiveProp]
    public ?string $deepLinkExpiresAt = null;

    #[LiveProp]
    public string $telegramStatus = 'absent';

    /**
     * Ключ перевода последней ошибки: текст формирует слой переводов.
     */
    public ?string $errorKey = null;

    public ?string $statusKey = null;

    public function __construct(
        private NotificationPreferencesPort $preferences,
        private NotificationChannelBindings $bindings,
        private CurrentNotificationUser $currentUser,
    ) {
    }

    public function mount(): void
    {
        $this->load();
    }

    #[LiveAction]
    public function refresh(): void
    {
        $this->errorKey = null;
        $this->statusKey = null;
        $this->load();
    }

    /**
     * Переключает канал строки локально: сервис вызывается только при сохранении.
     */
    #[LiveAction]
    public function toggleChannel(string $eventType, string $channel): void
    {
        $this->errorKey = null;
        $this->statusKey = null;

        foreach ($this->rows as $index => $row) {
            if ($row['event_type'] !== $eventType) {
                continue;
            }

            if (!\array_key_exists($channel, $row['channels'])) {
                return;
            }

            $this->rows[$index]['channels'][$channel] = !$row['channels'][$channel];

            return;
        }
    }

    #[LiveAction]
    public function save(): void
    {
        $this->errorKey = null;
        $this->statusKey = null;

        $user = $this->currentUser->current();

        if (null === $user) {
            $this->errorKey = 'notifications.preferences.error.unauthenticated';

            return;
        }

        $quietHours = $this->quietEnabled
            ? new QuietHours($this->quietFrom, $this->quietTo, $this->quietTimezone)
            : null;

        try {
            $snapshot = $this->preferences->save($user, array_map(
                static fn (array $row): PreferenceChange => new PreferenceChange(
                    $row['event_type'],
                    array_keys(array_filter($row['channels'])),
                    $quietHours,
                ),
                $this->rows,
            ));
        } catch (NotificationServiceRejected $exception) {
            $this->fail($exception->errorCode());

            return;
        } catch (NotificationServiceUnavailable) {
            $this->fail('NOTIFICATION_SERVICE_UNAVAILABLE');

            return;
        }

        $this->apply($snapshot);
        $this->available = true;
        $this->statusKey = 'notifications.preferences.saved';
    }

    #[LiveAction]
    public function startTelegram(): void
    {
        $this->errorKey = null;
        $this->statusKey = null;

        $user = $this->currentUser->current();

        if (null === $user) {
            $this->errorKey = 'notifications.preferences.error.unauthenticated';

            return;
        }

        try {
            $link = $this->bindings->startTelegram($user);
        } catch (NotificationServiceRejected $exception) {
            $this->fail($exception->errorCode());

            return;
        } catch (NotificationServiceUnavailable) {
            $this->fail('NOTIFICATION_SERVICE_UNAVAILABLE');

            return;
        }

        $this->deepLink = $link->deepLink;
        $this->deepLinkExpiresAt = $link->expiresAt;
        $this->telegramStatus = $link->status;
    }

    /**
     * @return list<string> каналы, которые вернул сервис
     */
    public function channels(): array
    {
        $channels = [];

        foreach ($this->rows as $row) {
            foreach (array_keys($row['channels']) as $channel) {
                if (!\in_array($channel, $channels, true)) {
                    $channels[] = $channel;
                }
            }
        }

        return $channels;
    }

    public function hasTelegramChannel(): bool
    {
        return \in_array('telegram', $this->channels(), true);
    }

    public function channelLabelKey(string $channel): string
    {
        return 'notifications.preferences.channel.'.$channel;
    }

    public function eventLabelKey(string $eventType): string
    {
        return 'notifications.event.'.str_replace('.', '_', $eventType);
    }

    public function sourceLabelKey(string $source): string
    {
        return 'notifications.preferences.source.'.$source;
    }

    /**
     * @return array<string, string> идентификатор таймзоны => он же (перевод не нужен)
     */
    public function timezoneOptions(): array
    {
        $zones = \DateTimeZone::listIdentifiers();

        return array_combine($zones, $zones);
    }

    private function load(): void
    {
        $user = $this->currentUser->current();

        if (null === $user) {
            $this->rows = [];
            $this->available = false;
            $this->errorKey = 'notifications.preferences.error.unauthenticated';

            return;
        }

        try {
            $snapshot = $this->preferences->read($user);
        } catch (NotificationServiceRejected $exception) {
            $this->fail($exception->errorCode());

            return;
        } catch (NotificationServiceUnavailable) {
            $this->fail('NOTIFICATION_SERVICE_UNAVAILABLE');

            return;
        }

        $this->apply($snapshot);
        $this->available = true;
        $this->errorKey = null;
        $this->loadTelegram($user);
    }

    private function apply(PreferencesSnapshot $snapshot): void
    {
        $this->rows = array_map(
            static fn (Preference $preference): array => [
                'event_type' => $preference->eventType,
                'channels' => array_fill_keys($preference->channels, true),
                'source' => $preference->source,
            ],
            $snapshot->preferences,
        );

        $quietHours = $snapshot->quietHours();
        $this->quietEnabled = null !== $quietHours;
        $this->quietFrom = $quietHours->from ?? '';
        $this->quietTo = $quietHours->to ?? '';
        $this->quietTimezone = $quietHours->timezone ?? '';
    }

    private function loadTelegram(NotificationUser $user): void
    {
        if (!$this->hasTelegramChannel()) {
            $this->telegramStatus = 'absent';

            return;
        }

        try {
            foreach ($this->bindings->read($user) as $binding) {
                if ('telegram' === $binding->channel) {
                    $this->telegramStatus = $binding->status;

                    return;
                }
            }
        } catch (NotificationServiceRejected|NotificationServiceUnavailable) {
            // Статус привязки — дополнительная информация: без него экран
            // настроек остаётся рабочим.
        }

        $this->telegramStatus = 'absent';
    }

    private function fail(string $code): void
    {
        // Коды сервиса передаются как есть: экран показывает текст по коду,
        // неизвестный код сводится к общей понятной формулировке.
        $this->errorKey = match ($code) {
            'NOTIFICATION_SERVICE_UNAVAILABLE' => 'notifications.preferences.error.notification_service_unavailable',
            'PREFERENCE_INVALID_CHANNEL' => 'notifications.preferences.error.preference_invalid_channel',
            'PREFERENCE_INVALID_EVENT_TYPE' => 'notifications.preferences.error.preference_invalid_event_type',
            'PREFERENCE_EVENT_TYPE_NOT_ALLOWED' => 'notifications.preferences.error.preference_event_type_not_allowed',
            'PREFERENCE_INVALID_LOCALE' => 'notifications.preferences.error.preference_invalid_locale',
            'PREFERENCE_INVALID_QUIET_HOURS' => 'notifications.preferences.error.preference_invalid_quiet_hours',
            'PREFERENCE_CRITICAL_CHANNEL_REQUIRED' => 'notifications.preferences.error.preference_critical_channel_required',
            'TELEGRAM_CHANNEL_DISABLED' => 'notifications.preferences.error.telegram_channel_disabled',
            'TELEGRAM_BINDING_ABSENT' => 'notifications.preferences.error.telegram_binding_absent',
            'TELEGRAM_LINK_TOKEN_INVALID' => 'notifications.preferences.error.telegram_link_token_invalid',
            'TELEGRAM_LINK_TOKEN_EXPIRED' => 'notifications.preferences.error.telegram_link_token_expired',
            default => 'notifications.preferences.error.generic',
        };

        if ('NOTIFICATION_SERVICE_UNAVAILABLE' === $code) {
            $this->available = false;
        }
    }
}
