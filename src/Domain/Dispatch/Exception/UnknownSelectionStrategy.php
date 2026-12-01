<?php

declare(strict_types=1);

namespace App\Domain\Dispatch\Exception;

use App\Domain\Exception\DomainException;

/**
 * Правило подбора не зарегистрировано (FR-DSP-125).
 *
 * Ошибка конфигурации, а не данных клиента: «первый попавшийся» кандидат
 * назначаться не должен, поэтому операция завершается ошибкой.
 */
final class UnknownSelectionStrategy extends DomainException
{
    public static function forKey(string $key): self
    {
        return new self(
            \sprintf('Правило подбора курьера "%s" не зарегистрировано.', $key),
            'UNKNOWN_SELECTION_STRATEGY',
        );
    }
}
