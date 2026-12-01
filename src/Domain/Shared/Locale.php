<?php

declare(strict_types=1);

namespace App\Domain\Shared;

use App\Domain\Shared\Exception\InvalidLocale;

/**
 * Локаль как значение домена.
 *
 * Заготовка этапа S0: показывает, как в домене выглядят строгие значения,
 * и служит точкой для arch- и unit-тестов. Проверка формата не зависит
 * от ICU и фреймворка.
 */
final readonly class Locale
{
    private const string PATTERN = '/^[a-z]{2,3}(_[A-Z]{2})?$/';

    private function __construct(
        private string $value,
    ) {
    }

    public static function fromString(string $value): self
    {
        if (1 !== preg_match(self::PATTERN, $value)) {
            throw InvalidLocale::becauseOfFormat($value);
        }

        return new self($value);
    }

    public function value(): string
    {
        return $this->value;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
