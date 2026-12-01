<?php

declare(strict_types=1);

namespace App\Infrastructure\Dispatch\Strategy;

use App\Domain\Dispatch\Contracts\CourierSelectionStrategy;
use App\Domain\Dispatch\CourierCandidate;
use App\Domain\Dispatch\SelectionContext;
use App\Domain\Dispatch\SelectionStrategyKey;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * «Ближайший курьер» (FR-DSP-121).
 *
 * Меньше всего путь до точки забора. Курьер без известной позиции не
 * исключается, но получает худший ранг (FR-DSP-116). Ничья разрешается
 * детерминированно: меньше назначений, затем идентификатор.
 */
#[AsTaggedItem(index: SelectionStrategyKey::NEAREST)]
final readonly class NearestCourierStrategy implements CourierSelectionStrategy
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
        $distance = ($left->distanceToPickupKm ?? \INF) <=> ($right->distanceToPickupKm ?? \INF);

        if (0 !== $distance) {
            return $distance;
        }

        return $left->assignmentsInShift <=> $right->assignmentsInShift
            ?: strcmp($left->courierId(), $right->courierId());
    }
}
