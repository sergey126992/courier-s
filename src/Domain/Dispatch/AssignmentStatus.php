<?php

declare(strict_types=1);

namespace App\Domain\Dispatch;

/**
 * Статус попытки назначения курьера (ЧТЗ 5.1).
 *
 * Активными считаются «назначено», «принято» и «забран»: на курьера и на заказ
 * допускается ровно одна активная попытка (FR-DSP-134).
 */
enum AssignmentStatus: string
{
    case Assigned = 'assigned';
    case Accepted = 'accepted';
    case PickedUp = 'picked_up';
    case Delivered = 'delivered';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function isActive(): bool
    {
        return self::Assigned === $this || self::Accepted === $this || self::PickedUp === $this;
    }

    /**
     * @return list<self>
     */
    public static function active(): array
    {
        return [self::Assigned, self::Accepted, self::PickedUp];
    }
}
