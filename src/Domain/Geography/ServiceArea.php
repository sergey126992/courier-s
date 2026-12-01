<?php

declare(strict_types=1);

namespace App\Domain\Geography;

use App\Domain\Geography\Exception\InvalidServiceArea;

/**
 * Район внутри зоны обслуживания: город делится на части, а зона может
 * покрывать несколько районов.
 *
 * Район — это уточнение к зоне: он нужен, чтобы показать, какие части города
 * обслуживаются, и чтобы сопоставить адрес (район, улица, дом) с зоной.
 * Решение о попадании точки в зону принимается по границе зоны (FR-GEO-113),
 * поэтому район не участвует в выборе зоны и не может её «переопределить».
 */
final readonly class ServiceArea
{
    private string $district;

    private string $zoneCode;

    /**
     * @throws InvalidServiceArea район или код зоны пусты
     */
    public function __construct(
        string $zoneCode,
        string $district,
        private Polygon $boundary,
        private bool $isActive = true,
    ) {
        $trimmedDistrict = trim($district);
        $trimmedZoneCode = mb_strtolower(trim($zoneCode));

        if ('' === $trimmedDistrict) {
            throw InvalidServiceArea::forDistrict();
        }

        if ('' === $trimmedZoneCode) {
            throw InvalidServiceArea::forZoneCode();
        }

        $this->district = $trimmedDistrict;
        $this->zoneCode = $trimmedZoneCode;
    }

    /**
     * Код зоны, к которой относится район.
     */
    public function zoneCode(): string
    {
        return $this->zoneCode;
    }

    /**
     * Название района.
     */
    public function district(): string
    {
        return $this->district;
    }

    /**
     * Граница района.
     */
    public function boundary(): Polygon
    {
        return $this->boundary;
    }

    /**
     * Действует ли район: деактивированный район остаётся в истории.
     */
    public function isActive(): bool
    {
        return $this->isActive;
    }
}
