<?php

declare(strict_types=1);

namespace App\Domain\Tracking\Exception;

use App\Domain\Exception\DomainException;
use App\Domain\Exception\ProblemDetailsProvider;

/**
 * Время точки не позже предыдущей точки назначения (FR-TRK-105).
 */
final class TrackingPointOutOfSequence extends DomainException implements ProblemDetailsProvider
{
    private function __construct(
        string $message,
        private readonly string $recordedAt,
        private readonly string $previousRecordedAt,
    ) {
        parent::__construct($message, 'TRACKING_POINT_OUT_OF_SEQUENCE');
    }

    public static function because(\DateTimeImmutable $recordedAt, \DateTimeImmutable $previous): self
    {
        return new self(
            \sprintf(
                'Время точки (%s) должно быть строго позже предыдущей точки назначения (%s).',
                $recordedAt->format(\DATE_ATOM),
                $previous->format(\DATE_ATOM),
            ),
            $recordedAt->format(\DATE_ATOM),
            $previous->format(\DATE_ATOM),
        );
    }

    /**
     * @return array{field: string, details: array<string, mixed>}
     */
    public function problemDetails(): array
    {
        return [
            'field' => 'recorded_at',
            'details' => [
                'recorded_at' => $this->recordedAt,
                'previous_recorded_at' => $this->previousRecordedAt,
            ],
        ];
    }
}
