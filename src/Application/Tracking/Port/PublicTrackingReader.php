<?php

declare(strict_types=1);

namespace App\Application\Tracking\Port;

use App\Application\Tracking\PublicTrackingView;

/**
 * Порт публичного трекинга по коду заказа (FR-TRK-134).
 */
interface PublicTrackingReader
{
    /**
     * @throws \App\Domain\Order\Exception\OrderNotFound код не найден
     */
    public function byTrackingCode(string $code): PublicTrackingView;
}
