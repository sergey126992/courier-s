<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Shared\Exception\InvalidLocale;
use App\Domain\Shared\Locale;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Юнит-уровень: домен без ядра, базы и фреймворка.
 */
final class LocaleTest extends TestCase
{
    #[Test]
    public function itCreatesLocaleFromValidString(): void
    {
        $locale = Locale::fromString('ru');

        self::assertSame('ru', $locale->value());
        self::assertSame('ru', (string) $locale);
    }

    #[Test]
    public function itAcceptsLanguageWithRegion(): void
    {
        self::assertSame('ru_RU', Locale::fromString('ru_RU')->value());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidLocales(): iterable
    {
        yield 'пустая строка' => [''];
        yield 'только регион' => ['_RU'];
        yield 'заглавные буквы языка' => ['RU'];
        yield 'пробел внутри' => ['ru RU'];
        yield 'нижний регистр региона' => ['ru_ru'];
        yield 'лишний суффикс' => ['ru_RU_RU'];
    }

    #[Test]
    #[DataProvider('invalidLocales')]
    public function itRejectsInvalidLocale(string $value): void
    {
        $this->expectException(InvalidLocale::class);

        Locale::fromString($value);
    }

    #[Test]
    public function itComparesByValue(): void
    {
        self::assertTrue(Locale::fromString('ru')->equals(Locale::fromString('ru')));
        self::assertFalse(Locale::fromString('ru')->equals(Locale::fromString('en')));
    }
}
