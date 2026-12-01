<?php

declare(strict_types=1);

namespace App\Infrastructure\Dispatch;

use App\Domain\Dispatch\Contracts\TransportSpeed;
use App\Domain\Identity\LightTransportKind;
use App\Domain\Identity\TransportType;
use App\Domain\Pricing\TransportParams;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;

/**
 * Скорость транспорта для правил подбора.
 *
 * Скорости и расписание часа пик живут в параметрах расчёта стоимости:
 * правила подбора используют те же значения, что и расчёт ETA заказа,
 * поэтому «лучший ETA» не расходится с обещанным сроком.
 */
final readonly class TransportSpeedAdapter implements TransportSpeed
{
    /**
     * @param ContainerInterface $params параметры транспорта по значению TransportType
     */
    public function __construct(
        #[AutowireLocator('app.pricing.params', indexAttribute: 'index')]
        private ContainerInterface $params,
    ) {
    }

    public function speedKmH(TransportType $transport, ?LightTransportKind $kind, \DateTimeImmutable $at): float
    {
        $params = $this->params->get($transport->value);

        if (!$params instanceof TransportParams) {
            throw new \LogicException(\sprintf('Не найдены параметры транспорта «%s».', $transport->value));
        }

        return $params->speedKmH($kind, $params->isPeakHour($at));
    }
}
