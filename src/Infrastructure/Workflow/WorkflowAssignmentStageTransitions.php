<?php

declare(strict_types=1);

namespace App\Infrastructure\Workflow;

use App\Application\Dispatch\Port\AssignmentStageTransitions;
use App\Domain\Dispatch\AssignmentStage;
use App\Domain\Dispatch\Exception\AssignmentNotFound;
use App\Infrastructure\Persistence\Doctrine\Entity\Dispatch\AssignmentRecord;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Workflow\Exception\NotEnabledTransitionException;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Этап назначения через Workflow.
 *
 * Порядок шагов: домен проверяет допустимость шага, Workflow применяет
 * переход к записи, затем фиксируется пачка. Транзакцию открывает сценарий.
 */
final readonly class WorkflowAssignmentStageTransitions implements AssignmentStageTransitions
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        #[Target('state_machine.assignment')]
        private WorkflowInterface $assignmentWorkflow,
    ) {
    }

    public function apply(string $assignmentId, AssignmentStage $stage): void
    {
        $record = $this->findRecord($assignmentId);

        if (null === $record) {
            throw AssignmentNotFound::withId($assignmentId);
        }

        try {
            $this->assignmentWorkflow->apply($record, $stage->transition());
        } catch (NotEnabledTransitionException $exception) {
            throw \App\Domain\Dispatch\Exception\AssignmentTransitionNotAllowed::because($record->getAssignmentStatus(), $stage->requires());
        }

        $this->entityManager->flush();
    }

    private function findRecord(string $assignmentId): ?AssignmentRecord
    {
        if (!Uuid::isValid($assignmentId)) {
            return null;
        }

        $record = $this->entityManager->find(AssignmentRecord::class, Uuid::fromString($assignmentId));

        return $record instanceof AssignmentRecord ? $record : null;
    }
}
