<?php

declare(strict_types=1);

namespace App\Domain\Dispatch;

use App\Domain\Order\OrderStatus;

/**
 * Этап назначения, который проходит курьер (FR-DSP-141…150).
 *
 * Этап знает свои требования: какой статус назначения нужен «до», какой
 * получается «после» и в какой статус уходит заказ. Порядок этапов совпадает
 * с машиной состояний заказа, поэтому расхождение невозможно.
 */
enum AssignmentStage: string
{
    case Accept = 'accept';
    case PickUp = 'pickup';
    case Deliver = 'deliver';
    case Fail = 'fail';

    /**
     * Переход в workflow назначения.
     */
    public function transition(): string
    {
        return match ($this) {
            self::Accept => 'accept',
            self::PickUp => 'pick_up',
            self::Deliver => 'deliver',
            self::Fail => 'fail',
        };
    }

    /**
     * Статус назначения, при котором этап допустим.
     */
    public function requires(): AssignmentStatus
    {
        return match ($this) {
            self::Accept => AssignmentStatus::Assigned,
            self::PickUp => AssignmentStatus::Accepted,
            self::Deliver, self::Fail => AssignmentStatus::PickedUp,
        };
    }

    /**
     * Статус назначения после этапа.
     */
    public function results(): AssignmentStatus
    {
        return match ($this) {
            self::Accept => AssignmentStatus::Accepted,
            self::PickUp => AssignmentStatus::PickedUp,
            self::Deliver => AssignmentStatus::Delivered,
            self::Fail => AssignmentStatus::Failed,
        };
    }

    /**
     * Статус заказа после этапа: заказ и назначение не расходятся.
     */
    public function orderStatus(): OrderStatus
    {
        return match ($this) {
            self::Accept => OrderStatus::Accepted,
            self::PickUp => OrderStatus::PickedUp,
            self::Deliver => OrderStatus::Delivered,
            self::Fail => OrderStatus::Failed,
        };
    }
}
