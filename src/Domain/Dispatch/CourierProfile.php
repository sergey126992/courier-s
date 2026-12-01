<?php

declare(strict_types=1);

namespace App\Domain\Dispatch;

use App\Domain\Identity\Exception\InvalidTransportKind;
use App\Domain\Identity\LightTransportKind;
use App\Domain\Identity\TransportType;

/**
 * Профиль курьера: чем он доставляет и работает ли сейчас (FR-IDN-304…306).
 *
 * Отдельного хранимого статуса доступности нет: доступность вычисляется
 * из профиля, смены и активного назначения (FR-DSP-111).
 */
final readonly class CourierProfile
{
    public function __construct(
        private string $courierId,
        private string $name,
        private TransportType $transport,
        private ?LightTransportKind $lightTransportKind,
        private bool $isActive,
    ) {
        if ('' === trim($this->courierId)) {
            throw new \InvalidArgumentException('Профиль курьера требует идентификатора пользователя.');
        }

        if (TransportType::Light === $this->transport && null === $this->lightTransportKind) {
            throw InvalidTransportKind::missing();
        }

        if (TransportType::Light !== $this->transport && null !== $this->lightTransportKind) {
            throw InvalidTransportKind::forType($this->transport->value);
        }
    }

    public function courierId(): string
    {
        return $this->courierId;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function transport(): TransportType
    {
        return $this->transport;
    }

    public function lightTransportKind(): ?LightTransportKind
    {
        return $this->lightTransportKind;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }
}
