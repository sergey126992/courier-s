<?php

declare(strict_types=1);

namespace App\Domain\Dispatch;

use App\Domain\Identity\LightTransportKind;
use App\Domain\Identity\TransportType;

/**
 * Курьер, прошедший жёсткие фильтры и участвующий в подборе.
 *
 * Позиция необязательна: кандидат без известной последней позиции не исключается,
 * но получает худший ранг (FR-DSP-116).
 */
final readonly class CourierCandidate
{
    public function __construct(
        public CourierProfile $profile,
        public string $shiftId,
        public ?float $distanceToPickupKm,
        public int $assignmentsInShift,
        public ?\DateTimeImmutable $lastPositionAt = null,
    ) {
    }

    public function courierId(): string
    {
        return $this->profile->courierId();
    }

    public function transport(): TransportType
    {
        return $this->profile->transport();
    }

    public function lightTransportKind(): ?LightTransportKind
    {
        return $this->profile->lightTransportKind();
    }

    public function hasPosition(): bool
    {
        return null !== $this->distanceToPickupKm;
    }
}
