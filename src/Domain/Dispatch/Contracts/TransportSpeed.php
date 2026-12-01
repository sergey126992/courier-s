<?php

declare(strict_types=1);

namespace App\Domain\Dispatch\Contracts;

use App\Domain\Identity\LightTransportKind;
use App\Domain\Identity\TransportType;

/**
 * Скорость транспорта для оценки времени подхода.
 *
 * Правило «лучший ETA» не читает конфигурацию само: скорость приходит
 * из параметров транспорта, а часы пик учитываются по времени подбора.
 */
interface TransportSpeed
{
    /**
     * Скорость в километрах в час для транспорта в указанный момент.
     */
    public function speedKmH(TransportType $transport, ?LightTransportKind $kind, \DateTimeImmutable $at): float;
}
