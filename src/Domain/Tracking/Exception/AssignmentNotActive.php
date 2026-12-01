<?php

declare(strict_types=1);

namespace App\Domain\Tracking\Exception;

use App\Domain\Dispatch\AssignmentStatus;
use App\Domain\Exception\DomainException;
use App\Domain\Exception\ProblemDetailsProvider;

/**
 * Точку можно отправить только по назначению в статусе «принято» или «забрано» (FR-TRK-101, FR-TRK-108).
 */
final class AssignmentNotActive extends DomainException implements ProblemDetailsProvider
{
    private function __construct(
        string $message,
        private readonly string $status,
    ) {
        parent::__construct($message, 'ASSIGNMENT_NOT_ACTIVE');
    }

    public static function because(string $assignmentId, AssignmentStatus $status): self
    {
        return new self(
            \sprintf('Назначение "%s" в статусе «%s»: действие доступно только в работе.', $assignmentId, $status->value),
            $status->value,
        );
    }

    /**
     * @return array{field: string, details: array<string, mixed>}
     */
    public function problemDetails(): array
    {
        return ['field' => 'assignment', 'details' => ['current_status' => $this->status]];
    }
}
