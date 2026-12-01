<?php

declare(strict_types=1);

namespace App\Domain\Tracking\Exception;

use App\Domain\Exception\DomainException;
use App\Domain\Exception\ProblemDetailsProvider;

/**
 * Время точки в будущем сверх допуска из конфигурации (FR-TRK-104).
 */
final class TrackingPointInFuture extends DomainException implements ProblemDetailsProvider
{
    private function __construct(
        string $message,
        private readonly string $recordedAt,
        private readonly string $limit,
    ) {
        parent::__construct($message, 'TRACKING_POINT_IN_FUTURE');
    }

    public static function because(\DateTimeImmutable $recordedAt, \DateTimeImmutable $limit): self
    {
        return new self(
            \sprintf('Время точки (%s) в будущем: допустимо не позже %s.', $recordedAt->format(\DATE_ATOM), $limit->format(\DATE_ATOM)),
            $recordedAt->format(\DATE_ATOM),
            $limit->format(\DATE_ATOM),
        );
    }

    /**
     * @return array{field: string, details: array<string, mixed>}
     */
    public function problemDetails(): array
    {
        return [
            'field' => 'recorded_at',
            'details' => ['recorded_at' => $this->recordedAt, 'limit' => $this->limit],
        ];
    }
}
