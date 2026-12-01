<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Request\Report;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Параметры отчёта по заказам (ЧТЗ 8.2).
 *
 * Отчёт не принимает фильтров сверх периода: разрез по транспорту всегда
 * полный. Значения без смещения трактуются в таймзоне приложения, поэтому
 * проверяется только разбор значения и порядок границ; предельная
 * длительность проверяется доменным правилом, чтобы предел приходил из
 * конфигурации.
 */
final readonly class OrderReportRequest
{
    public function __construct(
        public ?string $from = null,
        public ?string $to = null,
        #[Assert\Choice(choices: ['sync', 'async'], message: 'error.report.mode')]
        public ?string $mode = null,
    ) {
    }

    /**
     * Границы периода: формат ISO-8601 и порядок `to > from` (FR-RPT-145, FR-RPT-150).
     */
    #[Assert\Callback]
    public function validatePeriod(ExecutionContextInterface $context): void
    {
        $moments = [];

        foreach (['from' => $this->from, 'to' => $this->to] as $field => $value) {
            if (null === $value) {
                continue;
            }

            try {
                $moments[$field] = new \DateTimeImmutable($value);
            } catch (\Exception) {
                $context->buildViolation('error.report.period')
                    ->atPath($field)
                    ->addViolation();

                return;
            }
        }

        if (isset($moments['from'], $moments['to']) && $moments['to'] <= $moments['from']) {
            $context->buildViolation('error.report.to_before_from')
                ->atPath('to')
                ->addViolation();
        }
    }
}
