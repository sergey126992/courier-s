<?php

declare(strict_types=1);

namespace App\Infrastructure\ApiPlatform\State\Geography;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\ArrayPaginator;
use ApiPlatform\State\ProviderInterface;
use App\Application\Geography\ReadZones;
use App\Application\Geography\ZoneView;
use App\Infrastructure\ApiPlatform\Resource\Geography\ZoneResource;

/**
 * Поставщик списка зон для API Platform.
 *
 * Читает read-модель через сценарий, поэтому фильтры и пагинация остаются
 * делом HTTP-слоя, а не хранилища. Постраничная выборка ограничена так же,
 * как её объявляет операция ресурса.
 *
 * @implements ProviderInterface<ZoneResource>
 */
final readonly class ZoneCollectionProvider implements ProviderInterface
{
    /**
     * Размер страницы, если операция его не задала.
     */
    private const int DEFAULT_ITEMS_PER_PAGE = 20;

    public function __construct(
        private ReadZones $readZones,
    ) {
    }

    /**
     * @param array<string, mixed> $uriVariables
     * @param array<string, mixed> $context
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ArrayPaginator
    {
        $itemsPerPage = $operation instanceof CollectionOperationInterface
            ? ($operation->getPaginationItemsPerPage() ?? self::DEFAULT_ITEMS_PER_PAGE)
            : self::DEFAULT_ITEMS_PER_PAGE;

        $filters = $context['filters'] ?? [];
        $page = \is_array($filters) ? max(1, (int) ($filters['page'] ?? 1)) : 1;

        $code = \is_array($filters) && isset($filters['code']) ? (string) $filters['code'] : null;
        $active = \is_array($filters) && isset($filters['active']) ? filter_var($filters['active'], \FILTER_VALIDATE_BOOLEAN) : null;
        $district = \is_array($filters) && isset($filters['district']) ? (string) $filters['district'] : null;

        $zones = array_values(array_filter(
            ($this->readZones)(),
            static fn (ZoneView $zone): bool => (null === $code || $zone->code === $code)
                && (null === $active || $zone->isActive === $active)
                && (null === $district || \in_array($district, $zone->districts, true)),
        ));

        $resources = array_map(
            static fn (ZoneView $zone): ZoneResource => self::toResource($zone),
            $zones,
        );

        return new ArrayPaginator($resources, ($page - 1) * $itemsPerPage, $itemsPerPage);
    }

    private static function toResource(ZoneView $zone): ZoneResource
    {
        return new ZoneResource(
            $zone->code,
            $zone->name,
            $zone->boundary,
            ['amount' => $zone->baseFeeAmount, 'currency' => $zone->currency],
            $zone->isActive,
            $zone->districts,
        );
    }
}
