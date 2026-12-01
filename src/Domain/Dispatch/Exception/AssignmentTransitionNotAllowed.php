<?php

declare(strict_types=1);

namespace App\Domain\Dispatch\Exception;

use App\Domain\Dispatch\AssignmentStatus;
use App\Domain\Exception\DomainException;
use App\Domain\Exception\ProblemDetailsProvider;

/**
 * Шаг назначения недопустим из текущего статуса (FR-DSP-149).
 *
 * Код совпадает с кодом недопустимого перехода заказа: клиенту важно понять,
 * что порядок этапов нарушен, а не какой именно объект его нарушил.
 */
final class AssignmentTransitionNotAllowed extends DomainException implements ProblemDetailsProvider
{
    private function __construct(
        string $message,
        private readonly string $currentStatus,
        private readonly string $requiredStatus,
    ) {
        parent::__construct($message, 'ORDER_STATUS_TRANSITION_NOT_ALLOWED');
    }

    public static function because(AssignmentStatus $current, AssignmentStatus $required): self
    {
        return new self(
            \sprintf('Этап допустим из статуса «%s», а назначение в статусе «%s».', $required->value, $current->value),
            $current->value,
            $required->value,
        );
    }

    /**
     * @return array{field: string, details: array<string, mixed>}
     */
    public function problemDetails(): array
    {
        return [
            'field' => 'status',
            'details' => [
                'current_status' => $this->currentStatus,
                'required_status' => $this->requiredStatus,
            ],
        ];
    }
}
