<?php

declare(strict_types=1);

namespace App\Application\Notifications\Port;

use App\Application\Notifications\NotificationUser;
use App\Application\Notifications\PreferenceChange;
use App\Application\Notifications\PreferencesSnapshot;

/**
 * Предпочтения уведомлений пользователя (US-14).
 *
 * Источник истины — сервис оповещений: монолит читает эффективный набор
 * (`GET /api/v1/preferences`) и сохраняет его целиком (`PATCH`). Матрицы
 * каналов и перечня «роль → типы событий» здесь нет, `user_id` вычисляется
 * прокси из аутентифицированного пользователя и в форму не попадает
 * (FR-NTF-451, FR-NTF-461).
 */
interface NotificationPreferences
{
    /**
     * @throws \App\Domain\Notifications\Exception\NotificationServiceUnavailable
     * @throws \App\Domain\Notifications\Exception\NotificationServiceRejected
     */
    public function read(NotificationUser $user): PreferencesSnapshot;

    /**
     * @param list<PreferenceChange> $changes
     *
     * @throws \App\Domain\Notifications\Exception\NotificationServiceUnavailable
     * @throws \App\Domain\Notifications\Exception\NotificationServiceRejected
     */
    public function save(NotificationUser $user, array $changes): PreferencesSnapshot;
}
