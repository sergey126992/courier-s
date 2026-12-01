<?php

declare(strict_types=1);

namespace App\Application\Dispatch\Port;

use App\Domain\Dispatch\Shift;

/**
 * Порт хранилища смен курьеров.
 */
interface CourierShiftRepository
{
    public function nextIdentity(): string;

    public function findById(string $id): ?Shift;

    public function findOpenByCourier(string $courierId): ?Shift;

    /**
     * Все смены курьера в порядке начала.
     *
     * @return list<Shift>
     */
    public function findByCourier(string $courierId): array;

    public function save(Shift $shift): void;
}
