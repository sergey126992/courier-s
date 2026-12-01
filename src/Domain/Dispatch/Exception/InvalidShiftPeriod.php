<?php

declare(strict_types=1);

namespace App\Domain\Dispatch\Exception;

use App\Domain\Exception\DomainException;
use App\Domain\Exception\ProblemDetailsProvider;

/**
 * Период смены задан некорректно: в будущем, нулевой или перевёрнутый.
 */
final class InvalidShiftPeriod extends DomainException implements ProblemDetailsProvider
{
    private function __construct(
        string $message,
        private readonly string $field,
    ) {
        parent::__construct($message, 'INVALID_SHIFT_PERIOD');
    }

    public static function becauseEndNotAfterStart(\DateTimeImmutable $startedAt, \DateTimeImmutable $endedAt): self
    {
        return new self(
            \sprintf(
                'Время окончания смены (%s) обязано быть позже начала (%s).',
                $endedAt->format(\DATE_ATOM),
                $startedAt->format(\DATE_ATOM),
            ),
            'ended_at',
        );
    }

    public static function becauseStartInFuture(\DateTimeImmutable $startedAt, \DateTimeImmutable $now): self
    {
        return new self(
            \sprintf('Начало смены (%s) не может быть в будущем (сейчас %s).', $startedAt->format(\DATE_ATOM), $now->format(\DATE_ATOM)),
            'started_at',
        );
    }

    /**
     * @return array{field: string, details: array<string, mixed>}
     */
    public function problemDetails(): array
    {
        return ['field' => $this->field, 'details' => []];
    }
}
