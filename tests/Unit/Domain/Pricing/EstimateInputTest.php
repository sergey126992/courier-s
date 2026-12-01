<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Pricing;

use App\Domain\Identity\Exception\InvalidTransportKind;
use App\Domain\Identity\LightTransportKind;
use App\Domain\Identity\TransportType;
use App\Domain\Pricing\Distance;
use App\Domain\Pricing\EstimateInput;
use App\Domain\Pricing\Parcel;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Входные данные расчёта: вид лёгкого транспорта только вместе с типом «лёгкий» (FR-PRC-134).
 */
final class EstimateInputTest extends TestCase
{
    #[Test]
    public function itAcceptsLightTransportWithKind(): void
    {
        $input = $this->input(TransportType::Light, LightTransportKind::EBike);

        self::assertSame(TransportType::Light, $input->transport());
        self::assertSame(LightTransportKind::EBike, $input->lightTransportKind());
        self::assertFalse($input->isPaidParking());
    }

    #[Test]
    public function itAcceptsCarWithoutKind(): void
    {
        self::assertNull($this->input(TransportType::Car, null)->lightTransportKind());
    }

    #[Test]
    public function itRejectsLightTransportWithoutKind(): void
    {
        $this->expectException(InvalidTransportKind::class);

        $this->input(TransportType::Light, null);
    }

    #[Test]
    public function itRejectsKindForOtherTransport(): void
    {
        $this->expectException(InvalidTransportKind::class);

        $this->input(TransportType::OnFoot, LightTransportKind::Bicycle);
    }

    private function input(TransportType $transport, ?LightTransportKind $kind): EstimateInput
    {
        return new EstimateInput(
            $transport,
            $kind,
            Distance::fromKilometers(1.5),
            new Parcel(1500, 20, 20, 10),
            new \DateTimeImmutable('2026-03-01 10:00:00'),
        );
    }
}
