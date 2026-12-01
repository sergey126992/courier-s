<?php

declare(strict_types=1);

namespace App\Application\Dispatch;

use App\Domain\Order\TransitionAuthor;

/**
 * Команда назначения курьера на заказ (ЧТЗ 8.2).
 *
 * Курьер задаётся либо явно (`courierId`), либо подбирается правилом
 * (`strategy`), либо правилом из конфигурации, если не задано ни то, ни другое.
 */
final readonly class AssignCourierCommand
{
    public function __construct(
        public string $orderId,
        public ?string $courierId,
        public ?string $strategy,
        public TransitionAuthor $author,
        public ?string $reason = null,
    ) {
    }
}
