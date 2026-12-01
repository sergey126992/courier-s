<?php

declare(strict_types=1);

namespace App\Application\Geography;

use App\Application\Geography\Port\ZoneRepository;

/**
 * Список зон обслуживания для интерфейса.
 */
final readonly class ReadZones
{
    public function __construct(
        private ZoneRepository $zones,
    ) {
    }

    /**
     * @return list<ZoneView>
     */
    public function __invoke(): array
    {
        return $this->zones->readAll();
    }
}
