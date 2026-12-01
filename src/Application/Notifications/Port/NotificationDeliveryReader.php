<?php

declare(strict_types=1);

namespace App\Application\Notifications\Port;

use App\Application\Notifications\ReadModel\NotificationDeliveryView;

/**
 * Read-модель последней доставки уведомления по заказу (карточка заказа).
 */
interface NotificationDeliveryReader
{
    public function latestForOrder(string $orderId): ?NotificationDeliveryView;
}
