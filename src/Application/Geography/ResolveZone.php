<?php

declare(strict_types=1);

namespace App\Application\Geography;

use App\Application\Geography\Port\ZoneRepository;
use App\Domain\Geography\Coordinates;
use App\Domain\Geography\Exception\AddressOutsideServiceArea;
use App\Domain\Geography\Zone;
use App\Domain\Geography\ZoneResolver;

/**
 * Определение зоны по координатам адреса.
 *
 * Зону выбирает только сервер (FR-GEO-113): клиент не может её передать.
 * Проверка не обращается к внешним сервисам — границы лежат в базе (FR-GEO-116).
 */
final readonly class ResolveZone
{
    public function __construct(
        private ZoneRepository $zones,
        private ZoneResolver $resolver,
    ) {
    }

    /**
     * @throws AddressOutsideServiceArea точка не попадает ни в одну активную зону
     */
    public function __invoke(Coordinates $point): Zone
    {
        return $this->resolver->resolve($point, $this->zones->findActive());
    }
}
