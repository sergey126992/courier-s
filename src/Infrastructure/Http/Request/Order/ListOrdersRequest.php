<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Request\Order;

use App\Infrastructure\Http\Request\Common\ChoiceValues;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Параметры списка заказов (ЧТЗ 8.3).
 *
 * Допустимы только собственные параметры выборки: сортировка задана сервером,
 * поэтому поле сортировки клиентом не принимается (FR-ORD-133).
 */
final readonly class ListOrdersRequest
{
    /**
     * @param list<string> $status
     */
    public function __construct(
        #[Assert\Choice(callback: [ChoiceValues::class, 'orderStatuses'], multiple: true, message: 'error.order.status')]
        public array $status = [],
        public ?string $from = null,
        public ?string $to = null,
        public ?string $cursor = null,
        #[Assert\Positive(message: 'error.order.limit')]
        public ?int $limit = null,
        #[Assert\Choice(choices: ['next', 'prev'], message: 'error.order.direction')]
        public ?string $direction = null,
    ) {
    }

    /**
     * Границы периода — ISO 8601 с офсетом или без.
     */
    #[Assert\Callback]
    public function validatePeriod(ExecutionContextInterface $context): void
    {
        foreach (['from' => $this->from, 'to' => $this->to] as $field => $value) {
            if (null === $value) {
                continue;
            }

            try {
                new \DateTimeImmutable($value);
            } catch (\Exception) {
                $context->buildViolation('error.order.period')
                    ->atPath($field)
                    ->addViolation();
            }
        }
    }
}
