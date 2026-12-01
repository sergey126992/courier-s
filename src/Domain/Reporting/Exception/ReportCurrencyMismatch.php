<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Exception;

use App\Domain\Exception\DomainException;

/**
 * В периоде есть заказы с валютой, отличной от валюты отчёта (FR-RPT-153, FR-RPT-154).
 *
 * Смешивать валюты нельзя, а конвертации на этом этапе нет, поэтому отчёт
 * не строится вовсе — частичный результат вводил бы в заблуждение.
 */
final class ReportCurrencyMismatch extends DomainException
{
    private function __construct(string $message)
    {
        parent::__construct($message, 'REPORT_CURRENCY_MISMATCH');
    }

    public static function make(string $expected): self
    {
        return new self(\sprintf(
            'В периоде есть заказы с валютой, отличной от %s.',
            $expected,
        ));
    }
}
