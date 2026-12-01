<?php

declare(strict_types=1);

namespace App\Tests\Unit\Dispatch;

use App\Domain\Dispatch\Contracts\TransportSpeed;
use App\Domain\Dispatch\CourierCandidate;
use App\Domain\Dispatch\CourierProfile;
use App\Domain\Dispatch\SelectionContext;
use App\Domain\Geography\Coordinates;
use App\Domain\Identity\LightTransportKind;
use App\Domain\Identity\TransportType;
use App\Infrastructure\Dispatch\Strategy\BestEtaCourierStrategy;
use App\Infrastructure\Dispatch\Strategy\LeastLoadedCourierStrategy;
use App\Infrastructure\Dispatch\Strategy\NearestCourierStrategy;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Правила подбора курьера (FR-DSP-121…127).
 *
 * Правило только упорядочивает кандидатов: курьер без позиции не исключается,
 * а получает худший ранг, ничья разрешается детерминированно.
 */
final class SelectionStrategiesTest extends TestCase
{
    #[Test]
    public function nearestPrefersClosestCandidate(): void
    {
        $ranked = (new NearestCourierStrategy())->rank(
            [$this->candidate('c-far', 5.0), $this->candidate('c-near', 0.4), $this->candidate('c-mid', 2.0)],
            $this->context(),
        );

        self::assertSame(['c-near', 'c-mid', 'c-far'], $this->ids($ranked));
    }

    #[Test]
    public function nearestPutsCandidateWithoutPositionLast(): void
    {
        $ranked = (new NearestCourierStrategy())->rank(
            [$this->candidate('c-no-position', null), $this->candidate('c-near', 1.0)],
            $this->context(),
        );

        self::assertSame(['c-near', 'c-no-position'], $this->ids($ranked));
    }

    #[Test]
    public function nearestBreaksTiesByLoadThenByCourierId(): void
    {
        $ranked = (new NearestCourierStrategy())->rank(
            [
                $this->candidate('c-b', 1.0, 2),
                $this->candidate('c-a', 1.0, 2),
                $this->candidate('c-c', 1.0, 0),
            ],
            $this->context(),
        );

        self::assertSame(['c-c', 'c-a', 'c-b'], $this->ids($ranked));
    }

    #[Test]
    public function leastLoadedPrefersFewerAssignments(): void
    {
        $ranked = (new LeastLoadedCourierStrategy())->rank(
            [
                $this->candidate('c-busy', 0.1, 3),
                $this->candidate('c-free', 8.0, 0),
                $this->candidate('c-half', 2.0, 1),
            ],
            $this->context(),
        );

        self::assertSame(['c-free', 'c-half', 'c-busy'], $this->ids($ranked));
    }

    #[Test]
    public function leastLoadedBreaksTiesByDistance(): void
    {
        $ranked = (new LeastLoadedCourierStrategy())->rank(
            [$this->candidate('c-far', 4.0, 1), $this->candidate('c-near', 0.5, 1)],
            $this->context(),
        );

        self::assertSame(['c-near', 'c-far'], $this->ids($ranked));
    }

    #[Test]
    public function bestEtaComparesArrivalTimeWithOrderEta(): void
    {
        // Ближе, но пешком: 0.5 км при 4.5 км/ч ≈ 6.7 минуты; дальше на авто:
        // 2 км при 25 км/ч ≈ 4.8 минуты, поэтому автомобиль выигрывает.
        $ranked = (new BestEtaCourierStrategy($this->speed()))->rank(
            [
                $this->candidate('c-on-foot', 0.5, 0, 'on_foot'),
                $this->candidate('c-car', 2.0, 0, 'car'),
            ],
            $this->context(),
        );

        self::assertSame(['c-car', 'c-on-foot'], $this->ids($ranked));
    }

    #[Test]
    public function bestEtaPutsCandidateWithoutPositionLast(): void
    {
        $ranked = (new BestEtaCourierStrategy($this->speed()))->rank(
            [$this->candidate('c-no-position', null, 0, 'car'), $this->candidate('c-car', 1.0, 0, 'car')],
            $this->context(),
        );

        self::assertSame(['c-car', 'c-no-position'], $this->ids($ranked));
    }

    #[Test]
    public function rankingIsDeterministicRegardlessOfInputOrder(): void
    {
        $strategy = new NearestCourierStrategy();
        $candidates = [
            $this->candidate('c-3', 1.0),
            $this->candidate('c-1', 1.0),
            $this->candidate('c-2', 1.0),
        ];

        self::assertSame($this->ids($strategy->rank($candidates, $this->context())), $this->ids($strategy->rank(array_reverse($candidates), $this->context())));
    }

    private function candidate(
        string $courierId,
        ?float $distanceKm,
        int $assignmentsInShift = 0,
        string $transport = 'on_foot',
    ): CourierCandidate {
        return new CourierCandidate(
            new CourierProfile(
                $courierId,
                'Курьер '.$courierId,
                TransportType::from($transport),
                'light' === $transport ? LightTransportKind::Bicycle : null,
                true,
            ),
            'shift-'.$courierId,
            $distanceKm,
            $assignmentsInShift,
        );
    }

    private function context(): SelectionContext
    {
        return new SelectionContext(
            new Coordinates(55.7558, 37.6173),
            30,
            new \DateTimeImmutable('2026-03-02 12:00:00'),
        );
    }

    /**
     * Скорости по видам транспорта: подставной контракт, чтобы тест правила
     * не зависел от конфигурации и часа пик.
     */
    private function speed(): TransportSpeed
    {
        return new class implements TransportSpeed {
            public function speedKmH(TransportType $transport, ?LightTransportKind $kind, \DateTimeImmutable $at): float
            {
                return match ($transport) {
                    TransportType::OnFoot => 4.5,
                    TransportType::Light => 15.0,
                    TransportType::Car => 25.0,
                };
            }
        };
    }

    /**
     * @param list<CourierCandidate> $candidates
     *
     * @return list<string>
     */
    private function ids(array $candidates): array
    {
        return array_map(static fn (CourierCandidate $candidate): string => $candidate->courierId(), $candidates);
    }
}
