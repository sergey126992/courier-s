<?php

declare(strict_types=1);

namespace App\Domain\Order\Exception;

use App\Domain\Exception\DomainException;
use App\Domain\Exception\ProblemDetailsProvider;
use App\Domain\Order\OrderStatus;

/**
 * Переход статуса не предусмотрен правилами (FR-ORD-123).
 *
 * Клиент получает текущий статус в подробностях ошибки: без него непонятно,
 * что именно произошло с заказом.
 */
final class OrderStatusTransitionNotAllowed extends DomainException implements ProblemDetailsProvider
{
    private function __construct(
        string $message,
        private readonly string $from,
        private readonly string $to,
    ) {
        parent::__construct($message, 'ORDER_STATUS_TRANSITION_NOT_ALLOWED');
    }

    public static function make(OrderStatus $from, OrderStatus $to): self
    {
        return new self(
            \sprintf('Переход статуса «%s» → «%s» недопустим.', $from->value, $to->value),
            $from->value,
            $to->value,
        );
    }

    /**
     * Ошибка относится к статусу заказа; клиент получает текущий статус.
     *
     * @return array{field: string, details: array<string, mixed>}
     */
    public function problemDetails(): array
    {
        return [
            'field' => 'status',
            'details' => [
                'current_status' => $this->from,
                'target_status' => $this->to,
            ],
        ];
    }

    /**
     * Текущий статус заказа.
     */
    public function from(): string
    {
        return $this->from;
    }

    /**
     * Запрошенный статус.
     */
    public function to(): string
    {
        return $this->to;
    }
}
