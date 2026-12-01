<?php

declare(strict_types=1);

namespace App\Infrastructure\Pricing\Strategy;

use App\Domain\Identity\TransportType;
use App\Domain\Pricing\Contracts\DeliveryEstimateStrategy;
use App\Domain\Pricing\EstimateCalculator;
use App\Domain\Pricing\EstimateInput;
use App\Domain\Pricing\PriceQuote;
use App\Domain\Pricing\TransportParams;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * Расчёт для пешего курьера: без надбавок.
 *
 * Ключ совпадает со значением TransportType, поэтому выборка идёт по доменному
 * значению, а не по имени класса.
 */
#[AsTaggedItem(index: 'on_foot')]
final readonly class OnFootEstimateStrategy implements DeliveryEstimateStrategy
{
    public function __construct(
        private EstimateCalculator $calculator,
        private TransportParams $params,
    ) {
    }

    public function supports(EstimateInput $input): bool
    {
        return TransportType::OnFoot === $input->transport();
    }

    public function estimate(EstimateInput $input): PriceQuote
    {
        return $this->calculator->quote($input, $this->params);
    }
}
