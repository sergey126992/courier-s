<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Order;

use App\Domain\Order\OrderStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Таблица переходов статусов заказа (ЧТЗ 5.2, FR-ORD-122).
 *
 * Проверяется каждая пара «из → в»: допустимые пары разрешены, все остальные —
 * нет. Так правило нельзя «расширить» случайной правкой.
 */
final class OrderStatusTest extends TestCase
{
    /**
     * Допустимые переходы по ЧТЗ 5.2.
     *
     * @var array<string, list<string>>
     */
    private const ALLOWED = [
        'created' => ['assigned', 'cancelled'],
        'assigned' => ['accepted', 'cancelled'],
        'accepted' => ['picked_up', 'cancelled'],
        'picked_up' => ['delivered', 'failed'],
        'delivered' => ['closed'],
        'failed' => ['created'],
        'closed' => [],
        'cancelled' => [],
    ];

    #[Test]
    #[DataProvider('allPairs')]
    public function itKnowsEveryPairOfStatuses(OrderStatus $from, OrderStatus $to, bool $allowed): void
    {
        self::assertSame($allowed, $from->canTransitionTo($to));
        self::assertSame(
            $allowed,
            \in_array($to, $from->targets(), true),
            'Метод targets и проверка пары обязаны совпадать.',
        );
    }

    /**
     * @return iterable<string, array{OrderStatus, OrderStatus, bool}>
     */
    public static function allPairs(): iterable
    {
        foreach (OrderStatus::cases() as $from) {
            foreach (OrderStatus::cases() as $to) {
                $allowed = \in_array($to->value, self::ALLOWED[$from->value], true);

                yield $from->value.' → '.$to->value => [$from, $to, $allowed];
            }
        }
    }

    #[Test]
    public function itCountsOnlyDeclaredTransitions(): void
    {
        $pairs = 0;

        foreach (OrderStatus::cases() as $status) {
            $pairs += \count($status->targets());
        }

        self::assertSame(10, $pairs, 'В таблице ЧТЗ 5.2 ровно десять допустимых переходов.');
    }

    #[Test]
    public function itMarksOnlyClosedAndCancelledAsTerminal(): void
    {
        self::assertTrue(OrderStatus::Closed->isTerminal());
        self::assertTrue(OrderStatus::Cancelled->isTerminal());
        self::assertFalse(OrderStatus::Failed->isTerminal(), 'Неудачная попытка возвращает заказ в работу.');
        self::assertFalse(OrderStatus::Created->isTerminal());
        self::assertTrue(OrderStatus::Created->isActive());
        self::assertFalse(OrderStatus::Cancelled->isActive());
    }
}
