<?php

declare(strict_types=1);

namespace App\Domain\Dispatch\Exception;

use App\Domain\Exception\DomainException;

/**
 * Смена не найдена; чужая смена неотличима от несуществующей (ЧТЗ 8.1).
 */
final class ShiftNotFound extends DomainException
{
    public static function withId(string $shiftId): self
    {
        return new self(\sprintf('Смена "%s" не найдена.', $shiftId), 'SHIFT_NOT_FOUND');
    }
}
