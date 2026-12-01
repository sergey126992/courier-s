<?php

declare(strict_types=1);

namespace App\Application\Dispatch\Port;

use App\Domain\Dispatch\AssignmentStage;

/**
 * Порт смены этапа назначения.
 *
 * Сценарии не знают про Workflow: они просят «перевести назначение на этап»,
 * а проверку и запись статуса выполняет реализация.
 */
interface AssignmentStageTransitions
{
    /**
     * @throws \App\Domain\Dispatch\Exception\AssignmentTransitionNotAllowed этап недопустим из текущего статуса
     * @throws \App\Domain\Dispatch\Exception\AssignmentNotFound             назначение не найдено
     */
    public function apply(string $assignmentId, AssignmentStage $stage): void;
}
