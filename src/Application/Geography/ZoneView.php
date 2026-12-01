<?php

declare(strict_types=1);

namespace App\Application\Geography;

/**
 * Read-модель зоны для интерфейса и справочников.
 *
 * Сценарии и HTTP-слой видят зону так, как её показывает API: без Doctrine
 * и без доменных объектов, которые нельзя сериализовать напрямую.
 */
final readonly class ZoneView
{
    /**
     * @param array<string, mixed> $boundary  граница в формате GeoJSON
     * @param list<string>         $districts районы, которые покрывает зона
     */
    public function __construct(
        public string $code,
        public string $name,
        public array $boundary,
        public int $baseFeeAmount,
        public string $currency,
        public bool $isActive,
        public array $districts,
    ) {
    }
}
