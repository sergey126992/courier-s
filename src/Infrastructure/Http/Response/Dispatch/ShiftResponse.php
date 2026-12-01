<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Response\Dispatch;

use App\Domain\Dispatch\Shift;

/**
 * Представление смены курьера (ЧТЗ 8.1).
 *
 * Доменный объект наружу не отдаётся: время форматируется с офсетом,
 * статус смены — строкой.
 */
final class ShiftResponse
{
    private function __construct()
    {
    }

    /**
     * @return array<string, mixed>
     */
    public static function one(Shift $shift): array
    {
        return [
            'data' => [
                'id' => $shift->id(),
                'courier_id' => $shift->courierId(),
                'status' => $shift->isOpen() ? 'open' : 'closed',
                'zone' => $shift->zoneCode(),
                'started_at' => $shift->startedAt()->format(\DATE_ATOM),
                'ended_at' => $shift->endedAt()?->format(\DATE_ATOM),
            ],
        ];
    }
}
