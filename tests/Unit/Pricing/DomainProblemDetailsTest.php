<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing;

use App\Domain\Exception\ProblemDetailsProvider;
use App\Domain\Identity\TransportType;
use App\Domain\Pricing\Exception\ParcelOutsideDeliveryRadius;
use App\Domain\Pricing\Exception\ParcelTooHeavyForTransport;
use App\Domain\Pricing\Exception\UnsupportedTransport;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Доменные ошибки расчёта сами называют поле запроса и предметные подробности.
 *
 * HTTP-слой только раскладывает их в единый формат: домен не знает про статусы.
 */
final class DomainProblemDetailsTest extends TestCase
{
    #[Test]
    public function itPointsToParcelWeightWithTransportLimit(): void
    {
        $details = $this->details(ParcelTooHeavyForTransport::forParcel(TransportType::OnFoot, 3000));

        self::assertSame('parcel.weight_grams', $details['field']);
        self::assertSame(3000, $details['details']['max_weight_grams']);
        self::assertSame('on_foot', $details['details']['transport']);
    }

    #[Test]
    public function itPointsToDistanceWithTransportRadius(): void
    {
        $details = $this->details(ParcelOutsideDeliveryRadius::forDistance(TransportType::Car, 20.0));

        self::assertSame('distance_km', $details['field']);
        self::assertEqualsWithDelta(20.0, $details['details']['radius_km'], 0.0001);
        self::assertSame('car', $details['details']['transport']);
    }

    #[Test]
    public function itListsSupportedTransports(): void
    {
        $details = $this->details(UnsupportedTransport::forTransport(TransportType::Light));

        self::assertSame('transport', $details['field']);

        $supported = array_map(static fn (TransportType $type): string => $type->value, TransportType::cases());
        self::assertSame($supported, $details['details']['supported']);
    }

    /**
     * @return array{field: string, details: array<string, mixed>}
     */
    private function details(ProblemDetailsProvider $exception): array
    {
        return $exception->problemDetails();
    }
}
