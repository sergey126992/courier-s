<?php

declare(strict_types=1);

namespace App\Domain\Tracking;

use App\Domain\Geography\Coordinates;

/**
 * Последняя известная позиция: курьера или назначения (FR-TRK-111, FR-TRK-112).
 *
 * Одна позиция заменяет другую: история хранится в геоточках, а позиция нужна
 * подбору и трекингу и не растёт в количестве строк.
 */
final readonly class Position
{
    public function __construct(
        public Coordinates $coordinates,
        public \DateTimeImmutable $recordedAt,
    ) {
    }
}
