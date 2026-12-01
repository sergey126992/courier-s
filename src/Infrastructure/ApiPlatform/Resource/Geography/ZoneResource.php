<?php

declare(strict_types=1);

namespace App\Infrastructure\ApiPlatform\Resource\Geography;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use App\Infrastructure\ApiPlatform\State\Geography\ZoneCollectionProvider;

/**
 * Зона обслуживания как ресурс API Platform (ADR-0004: чтение декларативно).
 *
 * Наружу отдаётся проекция read-модели: записи хранения и ленивые связи
 * не участвуют в сериализации. Фильтры и полная пагинация раскрываются
 * в пункте 33; здесь — список с базовой постраничной выборкой.
 */
#[ApiResource(
    shortName: 'Zone',
    operations: [
        new GetCollection(
            uriTemplate: '/zones',
            provider: ZoneCollectionProvider::class,
            paginationItemsPerPage: 20,
        ),
    ],
)]
final readonly class ZoneResource
{
    /**
     * @param array<string, mixed>                 $boundary  граница в формате GeoJSON
     * @param array{amount: int, currency: string} $baseFee   базовая ставка зоны
     * @param list<string>                         $districts районы, покрытые зоной
     */
    public function __construct(
        public string $code,
        public string $name,
        public array $boundary,
        public array $baseFee,
        public bool $isActive,
        public array $districts,
    ) {
    }
}
