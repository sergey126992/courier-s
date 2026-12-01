<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Domain\Identity\Exception\InvalidTransportKind;
use App\Domain\Identity\LightTransportKind;
use App\Domain\Identity\TransportType;

/**
 * Проверенные входные данные расчёта.
 *
 * Вид лёгкого транспорта допускается только вместе с типом «лёгкий»:
 * несовместимая пара не создаётся вовсе.
 */
final readonly class EstimateInput
{
    /**
     * @throws InvalidTransportKind вид транспорта несовместим с типом
     */
    public function __construct(
        private TransportType $transport,
        private ?LightTransportKind $lightTransportKind,
        private Distance $distance,
        private Parcel $parcel,
        private \DateTimeImmutable $requestedAt,
        private bool $isPaidParking = false,
    ) {
        if (TransportType::Light === $this->transport) {
            if (null === $this->lightTransportKind) {
                throw InvalidTransportKind::missing();
            }
        } elseif (null !== $this->lightTransportKind) {
            throw InvalidTransportKind::forType($this->transport->value);
        }
    }

    /**
     * Тип транспорта.
     */
    public function transport(): TransportType
    {
        return $this->transport;
    }

    /**
     * Вид лёгкого транспорта, если он применим.
     */
    public function lightTransportKind(): ?LightTransportKind
    {
        return $this->lightTransportKind;
    }

    /**
     * Расстояние маршрута.
     */
    public function distance(): Distance
    {
        return $this->distance;
    }

    /**
     * Посылка.
     */
    public function parcel(): Parcel
    {
        return $this->parcel;
    }

    /**
     * Момент заявки — по нему определяется час пик.
     */
    public function requestedAt(): \DateTimeImmutable
    {
        return $this->requestedAt;
    }

    /**
     * Признак платной парковки в точке доставки.
     */
    public function isPaidParking(): bool
    {
        return $this->isPaidParking;
    }
}
