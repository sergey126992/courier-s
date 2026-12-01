<?php

declare(strict_types=1);

namespace App\Domain\Dispatch\Exception;

use App\Domain\Exception\DomainException;

/**
 * Смену нельзя закрыть, пока есть активное назначение (FR-DSP-106).
 */
final class ShiftHasActiveAssignment extends DomainException
{
    public static function forShift(string $shiftId): self
    {
        return new self(
            \sprintf('Смена "%s" не закрывается: есть активное назначение.', $shiftId),
            'SHIFT_HAS_ACTIVE_ASSIGNMENT',
        );
    }
}
