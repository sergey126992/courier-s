<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Exception;

use App\Domain\Exception\DomainException;
use App\Domain\Exception\ProblemDetailsProvider;

/**
 * Период отчёта длиннее допустимого (FR-RPT-146, FR-RPT-192).
 *
 * Предел приходит из конфигурации и попадает в пояснение: клиенту нужно
 * понимать, до какого значения сокращать период, а не догадываться.
 */
final class ReportPeriodTooLong extends DomainException implements ProblemDetailsProvider
{
    private function __construct(
        string $message,
        private readonly int $maxDays,
    ) {
        parent::__construct($message, 'REPORT_PERIOD_TOO_LONG');
    }

    public static function make(int $maxDays): self
    {
        return new self(
            \sprintf('Период отчёта не может превышать %d дней.', $maxDays),
            $maxDays,
        );
    }

    /**
     * @return array{field: string, details: array<string, mixed>}
     */
    public function problemDetails(): array
    {
        return [
            'field' => 'to',
            'details' => ['max_days' => $this->maxDays],
        ];
    }
}
