<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Order;

use App\Application\Order\OrderCursor;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Курсор keyset-пагинации: кодирование и разбор.
 *
 * Курсор непрозрачен для клиента, но обязан восстанавливаться без потерь:
 * иначе страницы начнут пересекаться.
 */
final class OrderCursorTest extends TestCase
{
    #[Test]
    public function itRoundTrips(): void
    {
        $cursor = new OrderCursor(new \DateTimeImmutable('2026-05-12T10:15:00+03:00'), '01a20000-0000-7000-8000-000000000001');

        $restored = OrderCursor::decode($cursor->encode());

        self::assertNotNull($restored);
        self::assertSame($cursor->id, $restored->id);
        self::assertSame(
            $cursor->createdAt->format(\DATE_ATOM),
            $restored->createdAt->format(\DATE_ATOM),
        );
    }

    #[Test]
    public function itIgnoresEmptyValue(): void
    {
        self::assertNull(OrderCursor::decode(null));
        self::assertNull(OrderCursor::decode(''));
    }

    #[Test]
    public function itRejectsMalformedValue(): void
    {
        self::assertNull(OrderCursor::decode('not-a-cursor'));
        self::assertNull(OrderCursor::decode(base64_encode('только дата без разделителя')));
    }
}
