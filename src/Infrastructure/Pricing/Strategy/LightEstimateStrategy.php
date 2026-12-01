<?php

declare(strict_types=1);

namespace App\Infrastructure\Pricing\Strategy;

use App\Domain\Identity\LightTransportKind;
use App\Domain\Identity\TransportType;
use App\Domain\Pricing\BreakdownCode;
use App\Domain\Pricing\Contracts\DeliveryEstimateStrategy;
use App\Domain\Pricing\EstimateCalculator;
use App\Domain\Pricing\EstimateInput;
use App\Domain\Pricing\PriceQuote;
use App\Domain\Pricing\Surcharge;
use App\Domain\Pricing\TransportParams;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * Расчёт для лёгкого транспорта: скорость зависит от вида,
 * надбавка за час пик действует только для самокатов.
 */
#[AsTaggedItem(index: 'light')]
final readonly class LightEstimateStrategy implements DeliveryEstimateStrategy
{
    /**
     * Виды транспорта, для которых действует надбавка за час пик.
     *
     * @var list<LightTransportKind>
     */
    private const array PEAK_SURCHARGE_KINDS = [
        LightTransportKind::Scooter,
        LightTransportKind::EScooter,
    ];

    public function __construct(
        private EstimateCalculator $calculator,
        private TransportParams $params,
    ) {
    }

    public function supports(EstimateInput $input): bool
    {
        return TransportType::Light === $input->transport();
    }

    public function estimate(EstimateInput $input): PriceQuote
    {
        // Строка надбавки присутствует всегда: вне часа пик и для других видов она нулевая.
        $percent = $this->isPeakSurchargeApplicable($input) ? $this->params->peakSurcharge() : 0.0;

        return $this->calculator->quote($input, $this->params, [
            Surcharge::percentage(BreakdownCode::Surge, BreakdownCode::Surge->label(), $percent),
        ]);
    }

    /**
     * Надбавка за час пик: самокат или электросамокат в интервале часа пик.
     */
    private function isPeakSurchargeApplicable(EstimateInput $input): bool
    {
        $kind = $input->lightTransportKind();

        return null !== $kind
            && \in_array($kind, self::PEAK_SURCHARGE_KINDS, true)
            && $this->params->isPeakHour($input->requestedAt());
    }
}
