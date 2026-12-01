<?php

declare(strict_types=1);

namespace App\Domain\Order\Exception;

use App\Domain\Exception\DomainException;

/**
 * Автор перехода не задан.
 */
final class InvalidTransitionAuthor extends DomainException
{
    public static function create(): self
    {
        return new self('Автор перехода статуса обязан быть указан.', 'INVALID_TRANSITION_AUTHOR');
    }
}
