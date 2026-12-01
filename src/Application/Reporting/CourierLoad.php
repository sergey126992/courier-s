<?php

declare(strict_types=1);

namespace App\Application\Reporting;

/**
 * Загрузка курьеров за период (FR-RPT-117…120).
 *
 * Значения намеренно дублируют часть `totals`: клиент показывает блок загрузки
 * отдельно, и расхождение между блоками было бы дефектом.
 */
final readonly class CourierLoad
{
    public function __construct(
        public int $activeCouriers,
        public ?float $deliveriesPerCourier,
        public float $shiftHours,
    ) {
    }
}
