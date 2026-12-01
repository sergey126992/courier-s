<?php

declare(strict_types=1);

namespace App\Application\Order\Port;

/**
 * Порт журнала статусов заказа.
 *
 * История только добавляется: изменение и удаление запрещены на уровне
 * хранилища (FR-ORD-126), поэтому у порта один метод записи первой строки.
 */
interface OrderStatusHistory
{
    /**
     * Записывает первую строку истории — создание заказа.
     */
    public function appendInitial(string $orderId, ?string $authorId, \DateTimeImmutable $occurredAt): void;
}
