<?php

declare(strict_types=1);

namespace App\Application\Notifications\Port;

use App\Application\Notifications\ChannelBinding;
use App\Application\Notifications\NotificationUser;
use App\Application\Notifications\TelegramBindingLink;

/**
 * Привязки каналов получателя в сервисе оповещений.
 *
 * Домена привязки в монолите нет: экран читает статус и выпускает deep-link
 * через сервис, подтверждение выполняет бот (FR-NTF-421).
 */
interface NotificationChannelBindings
{
    /**
     * @return list<ChannelBinding>
     *
     * @throws \App\Domain\Notifications\Exception\NotificationServiceUnavailable
     * @throws \App\Domain\Notifications\Exception\NotificationServiceRejected
     */
    public function read(NotificationUser $user): array;

    /**
     * @throws \App\Domain\Notifications\Exception\NotificationServiceUnavailable
     * @throws \App\Domain\Notifications\Exception\NotificationServiceRejected
     */
    public function startTelegram(NotificationUser $user): TelegramBindingLink;
}
