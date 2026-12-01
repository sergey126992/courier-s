<?php

declare(strict_types=1);

namespace App\Application\Pricing;

use App\Domain\Pricing\EstimateInput;
use App\Domain\Pricing\PriceQuote;

/**
 * Предварительный расчёт стоимости и срока доставки.
 *
 * Сценарий ничего не сохраняет и не знает про HTTP: он передаёт проверенные
 * входные данные компоненту выбора стратегии и возвращает результат.
 */
final readonly class EstimateDelivery
{
    public function __construct(
        private StrategyDeliveryEstimator $estimator,
    ) {
    }

    public function __invoke(EstimateInput $input): PriceQuote
    {
        return $this->estimator->estimate($input);
    }
}
