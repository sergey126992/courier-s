<?php

declare(strict_types=1);

namespace App\Tests\Support\Pricing;

use App\Domain\Pricing\Contracts\DeliveryEstimateStrategy;
use App\Domain\Pricing\EstimateInput;
use App\Domain\Pricing\PriceQuote;

/**
 * Заглушка стратегии без атрибута: ключ задаётся тегом в тесте.
 */
final class KeyedStrategyStub implements DeliveryEstimateStrategy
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
