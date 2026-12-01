<?php

declare(strict_types=1);

namespace App\Domain\Pricing\Exception;

use App\Domain\Exception\DomainException;
use App\Domain\Exception\ProblemDetailsProvider;
use App\Domain\Identity\TransportType;

/**
 * Расстояние маршрута больше радиуса обслуживания транспорта.
 */
final class ParcelOutsideDeliveryRadius extends DomainException implements ProblemDetailsProvider
{
    private function __construct(
        string $message,
        private readonly float $maxRadiusKm,
        private readonly TransportType $transport,
    ) {
        parent::__construct($message, 'PARCEL_OUTSIDE_DELIVERY_RADIUS');
    }

    public static function forDistance(TransportType $transport, float $maxRadiusKm): self
    {
        return new self(
            \sprintf(
                'Адрес вне радиуса обслуживания транспорта «%s»: радиус %s км.',
                $transport->value,
                $maxRadiusKm,
            ),
            $maxRadiusKm,
            $transport,
        );
    }

    /**
     * Радиус обслуживания транспорта в километрах.
     */
    /**
     * Ошибка относится к расстоянию: клиент получает радиус и транспорт.
     *
     * @return array{field: string, details: array<string, mixed>}
     */
    public function problemDetails(): array
    {
        return [
            'field' => 'distance_km',
            'details' => [
                'radius_km' => $this->maxRadiusKm,
                'transport' => $this->transport->value,
            ],
        ];
    }

    /**
     * Радиус обслуживания транспорта в километрах.
     */
    public function maxRadiusKm(): float
    {
        return $this->maxRadiusKm;
    }

    /**
     * Тип транспорта, для которого радиус превышен.
     */
    public function transport(): TransportType
    {
        return $this->transport;
    }
}
