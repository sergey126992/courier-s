<?php

declare(strict_types=1);

namespace App\Domain\Dispatch;

/**
 * Результат подбора: отобранные кандидаты и причины отказа остальным.
 *
 * Причины отказа не выбрасываются: при ручном назначении по ним выбирается
 * точный код ошибки (FR-DSP-136).
 */
final readonly class CandidateSelection
{
    /**
     * @param list<CourierCandidate>            $candidates кандидаты в порядке правила
     * @param array<string, CandidateRejection> $rejected   причины отказа по id курьера
     */
    public function __construct(
        public array $candidates,
        public array $rejected,
        public string $strategy,
    ) {
    }

    public function isEmpty(): bool
    {
        return [] === $this->candidates;
    }

    public function find(string $courierId): ?CourierCandidate
    {
        foreach ($this->candidates as $candidate) {
            if ($candidate->courierId() === $courierId) {
                return $candidate;
            }
        }

        return null;
    }

    public function rejectionOf(string $courierId): ?CandidateRejection
    {
        return $this->rejected[$courierId] ?? null;
    }

    /**
     * @return list<CourierCandidate>
     */
    public function limitedTo(int $limit): array
    {
        return \array_slice($this->candidates, 0, max(1, $limit));
    }
}
