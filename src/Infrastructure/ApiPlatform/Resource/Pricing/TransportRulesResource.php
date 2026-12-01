<?php

declare(strict_types=1);

namespace App\Infrastructure\ApiPlatform\Resource\Pricing;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use App\Infrastructure\ApiPlatform\State\Pricing\TransportRulesProvider;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Правила транспорта как ресурс чтения (пункт 33 плана).
 *
 * Значения берутся из типизированной конфигурации `courier.pricing`: это
 * справочник, а не таблица, поэтому провайдер не ходит в базу.
 */
#[ApiResource(
    shortName: 'TransportRule',
    operations: [
        new GetCollection(
            uriTemplate: '/transport-rules',
            provider: TransportRulesProvider::class,
            paginationEnabled: false,
        ),
    ],
    normalizationContext: ['groups' => ['transport_rule:read'], 'skip_null_values' => false],
)]
final readonly class TransportRulesResource
{
    /**
     * @param array{amount: int, currency: string}                                         $baseRate
     * @param array{amount: int, currency: string}                                         $ratePerKm
     * @param array{speed_km_h: float, peak_speed_km_h: float|null, peak_surcharge: float} $speed
     * @param array{amount: int, currency: string}|null                                    $parkingFee
     * @param array<string, float>                                                         $kindSpeeds скорости по видам лёгкого транспорта
     */
    public function __construct(
        #[Groups(['transport_rule:read'])]
        public string $transport,
        #[Groups(['transport_rule:read'])]
        public int $maxWeightGrams,
        #[Groups(['transport_rule:read'])]
        public float $maxRadiusKm,
        #[Groups(['transport_rule:read'])]
        public array $baseRate,
        #[Groups(['transport_rule:read'])]
        public array $ratePerKm,
        #[Groups(['transport_rule:read'])]
        public array $speed,
        #[Groups(['transport_rule:read'])]
        public int $handlingMinutes,
        #[Groups(['transport_rule:read'])]
        public ?array $parkingFee,
        #[Groups(['transport_rule:read'])]
        public array $kindSpeeds,
    ) {
    }
}
