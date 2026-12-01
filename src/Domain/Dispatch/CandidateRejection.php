<?php

declare(strict_types=1);

namespace App\Domain\Dispatch;

/**
 * Отказ кандидату с предметной подробностью (транспорт, зона).
 *
 * Подробность нужна, чтобы при ручном назначении клиент получил код
 * `COURIER_TRANSPORT_MISMATCH`/`COURIER_ZONE_MISMATCH`, а не общий отказ.
 */
final readonly class CandidateRejection
{
    public function __construct(
        public CandidateRejectionReason $reason,
        public ?string $detail = null,
    ) {
    }
}
