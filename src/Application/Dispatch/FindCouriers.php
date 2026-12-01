<?php

declare(strict_types=1);

namespace App\Application\Dispatch;

use App\Application\Dispatch\Port\CandidateSourceReader;
use App\Domain\Dispatch\CandidateRejection;
use App\Domain\Dispatch\CandidateRejectionReason;
use App\Domain\Dispatch\CandidateSelection;
use App\Domain\Dispatch\CourierCandidate;
use App\Domain\Dispatch\CourierProfile;
use App\Domain\Dispatch\SelectionContext;
use App\Domain\Geography\Contracts\DistanceProvider;
use App\Domain\Geography\Coordinates;
use App\Domain\Identity\TransportType;
use App\Domain\Order\Order;
use App\Domain\Pricing\TransportParams;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;

/**
 * Подбор курьеров на заказ (FR-DSP-111…127).
 *
 * Жёсткие фильтры отсекают курьеров, которые физически не могут взять заказ,
 * а правило подбора только упорядочивает оставшихся. Причины отказа
 * сохраняются: при ручном назначении по ним выбирается точный код ошибки.
 * Позиция курьера необязательна — курьер без известной позиции не исключается,
 * но правило получает `null` и ставит его в конец (FR-DSP-116).
 */
final readonly class FindCouriers
{
    /**
     * @param ContainerInterface $transportParams параметры транспорта по значению TransportType
     */
    public function __construct(
        private CandidateSourceReader $sources,
        private StrategyCourierSelector $strategies,
        private DistanceProvider $distance,
        #[AutowireLocator('app.pricing.params', indexAttribute: 'index')]
        private ContainerInterface $transportParams,
        #[Autowire('%courier.dispatch.strategy%')]
        private string $defaultStrategy,
    ) {
    }

    /**
     * Кандидаты на заказ в порядке выбранного правила.
     *
     * @throws \App\Domain\Dispatch\Exception\UnknownSelectionStrategy     правило не зарегистрировано
     * @throws \App\Domain\Geography\Exception\DistanceProviderUnavailable провайдер расстояний недоступен
     */
    public function __invoke(Order $order, ?string $strategyKey = null): CandidateSelection
    {
        $strategy = $strategyKey ?? $this->defaultStrategy;
        $params = $this->transportParams->get($order->transport()->value);

        if (!$params instanceof TransportParams) {
            throw new \LogicException(\sprintf('Не найдены параметры транспорта «%s».', $order->transport()->value));
        }

        $pickup = $order->pickupAddress()->coordinates();
        $candidates = [];
        $rejected = [];

        foreach ($this->sources->load() as $source) {
            $rejection = $this->reject($source, $order);

            if (null !== $rejection) {
                $rejected[$source->courierId] = $rejection;

                continue;
            }

            $distanceKm = null;

            if ($source->hasPosition()) {
                \assert(null !== $source->latitude && null !== $source->longitude);
                $distanceKm = $this->distance->distanceKm(
                    new Coordinates($source->latitude, $source->longitude),
                    $pickup,
                );

                if ($distanceKm > $params->maxRadiusKm()) {
                    $rejected[$source->courierId] = new CandidateRejection(
                        CandidateRejectionReason::TooFar,
                        \sprintf('%.2f км', $distanceKm),
                    );

                    continue;
                }
            }

            $candidates[] = new CourierCandidate(
                new CourierProfile(
                    $source->courierId,
                    $source->name,
                    $source->transport,
                    $source->lightTransportKind,
                    $source->isProfileActive,
                ),
                (string) $source->shiftId,
                null === $distanceKm ? null : round($distanceKm, 3),
                $source->assignmentsInShift,
            );
        }

        $context = new SelectionContext($pickup, $order->quote()->etaMinutes(), $order->requestedAt());

        return new CandidateSelection(
            $this->strategies->rank($strategy, $candidates, $context),
            $rejected,
            $strategy,
        );
    }

    /**
     * Причина отказа или null, если курьер подходит.
     */
    private function reject(CandidateSource $source, Order $order): ?CandidateRejection
    {
        if (!$source->isProfileActive) {
            return new CandidateRejection(CandidateRejectionReason::Inactive);
        }

        if (!$source->hasOpenShift()) {
            return new CandidateRejection(CandidateRejectionReason::NoOpenShift);
        }

        // Транспорт заказа и курьера обязаны совпадать: цена и срок посчитаны
        // именно под этот вид, а вес и радиус у видов разные (FR-DSP-113).
        if ($source->transport !== $order->transport()) {
            return new CandidateRejection(CandidateRejectionReason::TransportMismatch, $source->transport->value);
        }

        if (TransportType::Light === $source->transport
            && $source->lightTransportKind !== $order->lightTransportKind()) {
            $sourceKind = $source->lightTransportKind;

            return new CandidateRejection(
                CandidateRejectionReason::TransportMismatch,
                null === $sourceKind ? 'unknown' : $sourceKind->value,
            );
        }

        // Смена, ограниченная зоной, не берёт заказы других зон (FR-DSP-114).
        if (null !== $source->shiftZoneCode
            && mb_strtolower($source->shiftZoneCode) !== mb_strtolower($order->zoneCode())) {
            return new CandidateRejection(CandidateRejectionReason::ZoneMismatch, $source->shiftZoneCode);
        }

        // Одна активная попытка на курьера (FR-DSP-134).
        if ($source->hasActiveAssignment) {
            return new CandidateRejection(CandidateRejectionReason::Busy);
        }

        return null;
    }
}
