<?php

declare(strict_types=1);

namespace App\Tests\Support\Pricing;

use App\Domain\Pricing\Contracts\DeliveryEstimateStrategy;
use App\Domain\Pricing\EstimateInput;
use App\Domain\Pricing\PriceQuote;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * Заглушка стратегии с ключом в атрибуте: так подключаются реальные стратегии.
 */
#[AsTaggedItem(index: 'on_foot')]
final class TaggedStrategyStub implements DeliveryEstimateStrategy
{
    public function supports(EstimateInput $input): bool
    {
        return true;
    }

    public function estimate(EstimateInput $input): PriceQuote
    {
        throw new \LogicException('Заглушка расчёт не выполняет.');
    }
}
