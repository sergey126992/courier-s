<?php

declare(strict_types=1);

namespace App\Application\Order\Port;

/**
 * История статусов заказа для интерфейса.
 *
 * Read-модель: интерфейсу нужны только строка перехода, время и причина.
 * У самой истории нет чтения — она append-only, поэтому чтение живёт
 * отдельным портом, а не в репозитории сущностей.
 */
interface OrderTimelineReader
{
    /**
     * @return list<array{from: string|null, to: string, occurred_at: string, reason: string|null}>
     */
    public function read(string $orderId, int $limit = 20): array;
}
