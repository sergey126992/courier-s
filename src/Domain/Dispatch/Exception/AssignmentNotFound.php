<?php

declare(strict_types=1);

namespace App\Domain\Dispatch\Exception;

use App\Domain\Exception\DomainException;

/**
 * Назначение не найдено; чужое назначение неотличимо от несуществующего (FR-DSP-146).
 */
final class AssignmentNotFound extends DomainException
{
    public static function withId(string $assignmentId): self
    {
        return new self(\sprintf('Назначение "%s" не найдено.', $assignmentId), 'ASSIGNMENT_NOT_FOUND');
    }
}
