<?php

declare(strict_types=1);

namespace App\Domain\Order\Exception;

use App\Domain\Exception\DomainException;
use App\Domain\Exception\ProblemDetailsProvider;

/**
 * Момент заявки в прошлом сверх допуска (FR-ORD-113).
 *
 * Допуск задаётся конфигурацией: расхождение часов клиента и сервера
 * не должно превращаться в отказ.
 */
final class RequestedAtInPast extends DomainException implements ProblemDetailsProvider
{
    private function __construct(
        string $message,
        private readonly string $requestedAt,
        private readonly int $toleranceSeconds,
    ) {
        parent::__construct($message, 'REQUESTED_AT_IN_PAST');
    }

    public static function forTolerance(\DateTimeImmutable $requestedAt, int $toleranceSeconds): self
    {
        return new self(
            \sprintf('Момент заявки в прошлом: допускается расхождение не более %d секунд.', $toleranceSeconds),
            $requestedAt->format(\DATE_ATOM),
            $toleranceSeconds,
        );
    }

    /**
     * @return array{field: string, details: array<string, mixed>}
     */
    public function problemDetails(): array
    {
        return [
            'field' => 'requested_at',
            'details' => [
                'requested_at' => $this->requestedAt,
                'tolerance_seconds' => $this->toleranceSeconds,
            ],
        ];
    }
}
