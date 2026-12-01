<?php

declare(strict_types=1);

namespace App\Application\Pricing;

use App\Domain\Pricing\Contracts\DeliveryEstimateStrategy;
use App\Domain\Pricing\EstimateInput;
use App\Domain\Pricing\Exception\UnsupportedTransport;
use App\Domain\Pricing\PriceQuote;
use Psr\Container\ContainerInterface;

/**
 * Выбор правила расчёта по типу транспорта.
 *
 * Набор стратегий приходит ленивым локатором: ключ — значение TransportType,
 * поэтому в коде нет ни switch, ни match по типу. Локатор собирает
 * компиляторный проход `PricingStrategyPass`, который заодно проверяет,
 * что для каждого вида транспорта правило существует.
 *
 * Локатор, а не перебор всех стратегий: лишние объекты не создаются, а новый
 * транспорт подключается одним классом и одной регистрацией.
 */
final readonly class StrategyDeliveryEstimator
{
    /**
     * @param ContainerInterface $strategies локатор стратегий по ключу транспорта
     */
    public function __construct(
        private ContainerInterface $strategies,
    ) {
    }

    /**
     * @throws UnsupportedTransport для типа транспорта нет стратегии
     */
    public function estimate(EstimateInput $input): PriceQuote
    {
        $key = $input->transport()->value;

        if (!$this->strategies->has($key)) {
            throw UnsupportedTransport::forTransport($input->transport());
        }

        $strategy = $this->strategies->get($key);

        if (!$strategy instanceof DeliveryEstimateStrategy) {
            throw new \LogicException(\sprintf('Сервис расчёта "%s" не реализует контракт стратегии.', $key));
        }

        return $strategy->estimate($input);
    }
}
