<?php

declare(strict_types=1);

namespace App\Application\Tracking;

use App\Application\Dispatch\Port\AssignmentRepository;
use App\Application\Shared\Port\Clock;
use App\Application\Tracking\Port\PositionCacheInvalidator;
use App\Application\Tracking\Port\PositionStore;
use App\Application\Tracking\Port\TrackingPointRepository;
use App\Domain\Dispatch\Assignment;
use App\Domain\Dispatch\AssignmentStatus;
use App\Domain\Geography\Coordinates;
use App\Domain\Tracking\Exception\AssignmentNotActive;
use App\Domain\Tracking\TrackingPoint;
use App\Domain\Tracking\TrackingRules;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Приём геоточки по назначению (FR-TRK-101…108).
 *
 * Одна транзакция: точка в ленту, последняя позиция назначения, последняя
 * позиция курьера. После коммита сбрасывается кэш последней позиции —
 * читатели видят новую точку сразу, но пересчёт трекинга остаётся за чтением.
 */
final readonly class RecordPoint
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private AssignmentRepository $assignments,
        private TrackingPointRepository $points,
        private PositionStore $positions,
        private PositionCacheInvalidator $cache,
        private TrackingRules $rules,
        private Clock $clock,
    ) {
    }

    /**
     * @throws AssignmentNotActive                                       назначение не в работе
     * @throws \App\Domain\Tracking\Exception\TrackingPointOutOfSequence точка не позже предыдущей
     * @throws \App\Domain\Tracking\Exception\TrackingPointInFuture      время в будущем сверх допуска
     */
    public function __invoke(string $assignmentId, Coordinates $coordinates, ?\DateTimeImmutable $recordedAt = null): TrackingPoint
    {
        $assignment = $this->assignments->findById($assignmentId)
            ?? throw \App\Domain\Dispatch\Exception\AssignmentNotFound::withId($assignmentId);

        if (!\in_array($assignment->status(), [AssignmentStatus::Accepted, AssignmentStatus::PickedUp], true)) {
            throw AssignmentNotActive::because($assignmentId, $assignment->status());
        }

        $now = $this->clock->now();
        $point = new TrackingPoint($coordinates, $recordedAt ?? $now);

        $this->rules->assertNotFromFuture($point, $now);
        $this->rules->assertInSequence($point, $this->points->lastForAssignment($assignmentId));

        $this->entityManager->wrapInTransaction(function () use ($assignment, $point, $assignmentId): void {
            $this->points->append($assignmentId, $assignment->orderId(), $assignment->courierId(), $point);
            $this->positions->upsertForAssignment($assignmentId, $assignment->orderId(), $assignment->courierId(), $point->position());
            $this->positions->upsertForCourier($assignment->courierId(), $point->position());
        });

        $this->cache->invalidate($assignment->orderId(), $assignment->courierId(), $assignmentId);

        return $point;
    }

    /**
     * Назначение по идентификатору — для проверки прав в HTTP-слое.
     */
    public function assignment(string $assignmentId): Assignment
    {
        return $this->assignments->findById($assignmentId)
            ?? throw \App\Domain\Dispatch\Exception\AssignmentNotFound::withId($assignmentId);
    }
}
