<?php

declare(strict_types=1);

namespace App\Infrastructure\Dispatch\Strategy;

use App\Domain\Dispatch\Contracts\CourierSelectionStrategy;
use App\Domain\Dispatch\Contracts\TransportSpeed;
use App\Domain\Dispatch\CourierCandidate;
use App\Domain\Dispatch\SelectionContext;
use App\Domain\Dispatch\SelectionStrategyKey;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * «Лучший ETA» (FR-DSP-123).
 *
 * Сравнивается время прибытия курьера к точке забора с учётом скорости его
 * транспорта и часа пик плюс срок доставки заказа. Курьер без позиции
 * получает худший ранг.
 */
#[AsTaggedItem(index: SelectionStrategyKey::BEST_ETA)]
final readonly class BestEtaCourierStrategy implements CourierSelectionStrategy
{
    public function __construct(
        private TransportSpeed $speed,
    ) {
    }

    /**
     * @param list<CourierCandidate> $candidates
     *
     * @return list<CourierCandidate>
     */
    public function rank(array $candidates, SelectionContext $context): array
    {
        usort(
            $candidates,
            fn (CourierCandidate $left, CourierCandidate $right): int => $this->compare($left, $right, $context),
        );

        return $candidates;
    }

    private function compare(CourierCandidate $left, CourierCandidate $right, SelectionContext $context): int
    {
        return ($this->etaMinutes($left, $context) <=> $this->etaMinutes($right, $context))
            ?: ($left->assignmentsInShift <=> $right->assignmentsInShift)
            ?: strcmp($left->courierId(), $right->courierId());
    }

    /**
     * Полное время доставки: подъезд курьера к забору и сам маршрут заказа.
     */
    private function etaMinutes(CourierCandidate $candidate, SelectionContext $context): float
    {
        if (null === $candidate->distanceToPickupKm) {
            return \INF;
        }

        $speed = $this->speed->speedKmH(
            $candidate->transport(),
            $candidate->lightTransportKind(),
            $context->requestedAt,
        );

        $approach = $candidate->distanceToPickupKm / $speed * 60.0;

        return $approach + $context->orderEtaMinutes;
    }
}
