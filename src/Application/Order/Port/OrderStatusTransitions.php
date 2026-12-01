<?php

declare(strict_types=1);

namespace App\Application\Order\Port;

use App\Domain\Order\OrderStatus;
use App\Domain\Order\StatusTransition;
use App\Domain\Order\TransitionAuthor;

/**
 * Порт смены статуса заказа.
 *
 * Сценарии не знают про Workflow: они просят «перевести заказ в статус»,
 * а проверку пары, прав и запись истории выполняет реализация.
 */
interface OrderStatusTransitions
{
    /**
     * @throws \App\Domain\Order\Exception\OrderStatusTransitionNotAllowed пара статусов недопустима
     * @throws \App\Domain\Order\Exception\OrderNotFound                   заказ не найден
     */
    public function apply(
        string $orderId,
        OrderStatus $target,
        TransitionAuthor $author,
        ?string $reason = null,
    ): StatusTransition;
}
