<?php

declare(strict_types=1);

namespace App\Domain\Security\Subject;

/**
 * Заказ как субъект проверки прав.
 *
 * Voter'у достаточно знать владельца: остальные правила (например, «отмена
 * только до забора») — доменные и проверяются в самом заказе.
 */
interface OrderSubject
{
    /**
     * Идентификатор отправителя, создавшего заказ.
     */
    public function ownerId(): string;
}
