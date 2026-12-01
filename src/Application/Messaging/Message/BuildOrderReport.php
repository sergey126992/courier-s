<?php

declare(strict_types=1);

namespace App\Application\Messaging\Message;

/**
 * Команда построения отчёта по заказам вне HTTP-запроса.
 *
 * Тяжёлый период считается воркером: клиент получает 202 и номер отчёта,
 * а очередь обеспечивает повторы и изоляцию «отравленных» сообщений
 * (пункты 25 и 28 плана).
 */
final readonly class BuildOrderReport
{
    public function __construct(
        public string $reportId,
        public string $requestedBy,
        public ?string $from = null,
        public ?string $to = null,
    ) {
    }
}
