<?php

declare(strict_types=1);

namespace App\Domain\Geography\Exception;

use App\Domain\Exception\DomainException;
use App\Domain\Geography\Coordinates;

/**
 * Адрес не попадает ни в одну активную зону обслуживания (FR-GEO-114).
 */
final class AddressOutsideServiceArea extends DomainException
{
    private function __construct(
        string $message,
        private readonly float $latitude,
        private readonly float $longitude,
    ) {
        parent::__construct($message, 'ADDRESS_OUTSIDE_SERVICE_AREA');
    }

    public static function forCoordinates(Coordinates $coordinates): self
    {
        return new self(
            \sprintf(
                'Адрес (%s, %s) вне зоны обслуживания.',
                $coordinates->latitude(),
                $coordinates->longitude(),
            ),
            $coordinates->latitude(),
            $coordinates->longitude(),
        );
    }

    /**
     * Широта адреса, оставшегося вне зон.
     */
    public function latitude(): float
    {
        return $this->latitude;
    }

    /**
     * Долгота адреса, оставшегося вне зон.
     */
    public function longitude(): float
    {
        return $this->longitude;
    }
}
