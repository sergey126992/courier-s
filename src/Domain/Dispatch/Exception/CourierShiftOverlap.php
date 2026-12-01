<?php

declare(strict_types=1);

namespace App\Domain\Dispatch\Exception;

use App\Domain\Exception\DomainException;

/**
 * Период новой смены пересекается с существующей (FR-DSP-103).
 */
final class CourierShiftOverlap extends DomainException
{
    public static function because(\DateTimeImmutable $startedAt, \DateTimeImmutable $existingStartedAt): self
    {
        return new self(
            \sprintf(
                'Смена с %s пересекается со сменой, начатой %s.',
                $startedAt->format(\DATE_ATOM),
                $existingStartedAt->format(\DATE_ATOM),
            ),
            'COURIER_SHIFT_OVERLAP',
        );
    }
}
