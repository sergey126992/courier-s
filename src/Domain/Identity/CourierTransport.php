<?php

declare(strict_types=1);

namespace App\Domain\Identity;

use App\Domain\Identity\Exception\InvalidTransportKind;

/**
 * Транспорт курьера как значение с инвариантом: вид лёгкого транспорта
 * можно указать только для `light` и нельзя — для остальных.
 */
final readonly class CourierTransport
{
    private function __construct(
        private TransportType $type,
        private ?LightTransportKind $kind = null,
    ) {
    }

    public static function onFoot(): self
    {
        return new self(TransportType::OnFoot);
    }

    public static function car(): self
    {
        return new self(TransportType::Car);
    }

    public static function light(LightTransportKind $kind): self
    {
        return new self(TransportType::Light, $kind);
    }

    public static function fromValues(TransportType $type, ?LightTransportKind $kind): self
    {
        if (TransportType::Light === $type) {
            if (null === $kind) {
                throw InvalidTransportKind::missing();
            }

            return new self($type, $kind);
        }

        if (null !== $kind) {
            throw InvalidTransportKind::forType($type->value);
        }

        return new self($type);
    }

    public function type(): TransportType
    {
        return $this->type;
    }

    public function kind(): ?LightTransportKind
    {
        return $this->kind;
    }
}
