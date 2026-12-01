<?php

declare(strict_types=1);

namespace App\Application\Dispatch;

use App\Domain\Identity\LightTransportKind;
use App\Domain\Identity\TransportType;

/**
 * Сырые данные курьера для подбора.
 *
 * Читаются одним запросом (профиль, открытая смена, последняя позиция, счётчики),
 * а жёсткие фильтры применяет сценарий: правила подбора должны быть
 * проверяемы без базы.
 */
final readonly class CandidateSource
{
    public function __construct(
        public string $courierId,
        public string $name,
        public TransportType $transport,
        public ?LightTransportKind $lightTransportKind,
        public bool $isProfileActive,
        public ?string $shiftId,
        public ?string $shiftZoneCode,
        public ?float $latitude,
        public ?float $longitude,
        public bool $hasActiveAssignment,
        public int $assignmentsInShift,
    ) {
    }

    public function hasOpenShift(): bool
    {
        return null !== $this->shiftId;
    }

    public function hasPosition(): bool
    {
        return null !== $this->latitude && null !== $this->longitude;
    }
}
