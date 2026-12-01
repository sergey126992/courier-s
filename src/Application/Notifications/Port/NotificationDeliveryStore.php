<?php

declare(strict_types=1);

namespace App\Application\Notifications\Port;

use App\Application\Notifications\NotificationDeliveryData;

/**
 * Проекция доставки уведомлений: запись и чтение (FR-NTF-212).
 *
 * Запись идемпотентна по `message_id`; чтение отдаёт последнюю доставку
 * по заказу для карточки.
 */
interface NotificationDeliveryStore
{
    /**
     * Сохраняет доставку; повтор с тем же `message_id` ничего не меняет.
     *
     * @return bool true — строка добавлена, false — уже была
     */
    public function save(NotificationDeliveryData $delivery): bool;
}
