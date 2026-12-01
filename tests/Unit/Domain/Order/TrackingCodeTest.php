<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Order;

use App\Domain\Order\Exception\InvalidTrackingCode;
use App\Domain\Order\TrackingCode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Публичный код трекинга: формат и генерация.
 */
final class TrackingCodeTest extends TestCase
{
    #[Test]
    public function itGeneratesOpaqueCodes(): void
    {
        $first = TrackingCode::generate();
        $second = TrackingCode::generate();

        self::assertMatchesRegularExpression('/^trk_[a-z0-9]{16}$/', $first->value());
        self::assertFalse($first->equals($second));
        self::assertSame($first->value(), (string) $first);
    }

    #[Test]
    public function itRestoresFromString(): void
    {
        $code = TrackingCode::fromString('trk_0123456789abcdef');

        self::assertSame('trk_0123456789abcdef', $code->value());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidCodes(): iterable
    {
        yield 'без префикса' => ['0123456789abcdef'];
        yield 'верхний регистр' => ['trk_0123456789ABCDEF'];
        yield 'слишком короткий' => ['trk_0123'];
        yield 'посторонние символы' => ['trk_0123-4567'];
    }

    #[Test]
    #[DataProvider('invalidCodes')]
    public function itRejectsInvalidCode(string $value): void
    {
        $this->expectException(InvalidTrackingCode::class);

        (void) TrackingCode::fromString($value);
    }
}
