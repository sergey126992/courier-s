<?php

declare(strict_types=1);

namespace App\Infrastructure\Dispatch\Strategy;

use App\Domain\Dispatch\Contracts\CourierSelectionStrategy;
use App\Domain\Dispatch\CourierCandidate;
use App\Domain\Dispatch\SelectionContext;
use App\Domain\Dispatch\SelectionStrategyKey;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * «Наименее загруженный курьер» (FR-DSP-122).
 *
 * Меньше всего назначений за текущую смену; расстояние — второй критерий,
 * идентификатор — третий, чтобы результат не зависел от порядка записей.
 */
#[AsTaggedItem(index: SelectionStrategyKey::LEAST_LOADED)]
final readonly class LeastLoadedCourierStrategy implements CourierSelectionStrategy
{
    /**
     * @param list<CourierCandidate> $candidates
     *
     * @return list<CourierCandidate>
     */
    public function rank(array $candidates, SelectionContext $context): array
    {
        usort($candidates, static fn (CourierCandidate $left, CourierCandidate $right): int => self::compare($left, $right));

        return $candidates;
    }

    private static function compare(CourierCandidate $left, CourierCandidate $right): int
    {
        return ($left->assignmentsInShift <=> $right->assignmentsInShift)
            ?: (($left->distanceToPickupKm ?? \INF) <=> ($right->distanceToPickupKm ?? \INF))
            ?: strcmp($left->courierId(), $right->courierId());
    }
}
