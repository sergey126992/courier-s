<?php

declare(strict_types=1);

namespace App\Application\Tracking\Port;

use App\Domain\Order\OrderStatus;

/**
 * Подписи статусов для публичного ответа (FR-TRK-134).
 *
 * Тексты живут в переводах, поэтому порт отдаёт ключ, а не строку.
 */
interface StatusLabels
{
    public function keyFor(OrderStatus $status): string;
}
