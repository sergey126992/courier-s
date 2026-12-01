<?php

declare(strict_types=1);

namespace App\Domain\Dispatch;

/**
 * Причина, по которой курьер не попал в список кандидатов (FR-DSP-112…116).
 */
enum CandidateRejectionReason: string
{
    case NoProfile = 'no_profile';
    case Inactive = 'inactive';
    case NoOpenShift = 'no_open_shift';
    case TransportMismatch = 'transport_mismatch';
    case ZoneMismatch = 'zone_mismatch';
    case Busy = 'busy';
    case TooFar = 'too_far';

    /**
     * Пояснение для человека: используется в тексте ошибки.
     */
    public function describe(): string
    {
        return match ($this) {
            self::NoProfile => 'профиль курьера не найден',
            self::Inactive => 'профиль деактивирован',
            self::NoOpenShift => 'нет открытой смены',
            self::TransportMismatch => 'другой транспорт',
            self::ZoneMismatch => 'смена ограничена другой зоной',
            self::Busy => 'есть активное назначение',
            self::TooFar => 'курьер слишком далеко от точки забора',
        };
    }
}
