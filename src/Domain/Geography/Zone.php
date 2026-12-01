<?php

declare(strict_types=1);

namespace App\Domain\Geography;

use App\Domain\Geography\Exception\InvalidZone;
use App\Domain\Pricing\Money;

/**
 * Зона обслуживания: код, название, граница и базовая ставка.
 *
 * Код зоны неизменяем и сравнивается без учёта регистра (FR-GEO-103):
 * поэтому в сравнивающих методах он приводится к нижнему регистру,
 * а в остальных местах отдаётся в том виде, в каком задан.
 */
final readonly class Zone
{
    private const string CODE_PATTERN = '/^[a-z0-9][a-z0-9_-]{1,31}$/';

    private string $code;

    private string $name;

    /**
     * @throws InvalidZone код или название не соответствуют правилам
     */
    public function __construct(
        string $code,
        string $name,
        private Polygon $boundary,
        private Money $baseFee,
        private bool $isActive = true,
    ) {
        $normalizedCode = mb_strtolower(trim($code));

        if (1 !== preg_match(self::CODE_PATTERN, $normalizedCode)) {
            throw InvalidZone::forCode($code);
        }

        $trimmedName = trim($name);

        if ('' === $trimmedName) {
            throw InvalidZone::forName();
        }

        $this->code = $normalizedCode;
        $this->name = $trimmedName;
    }

    /**
     * Код зоны в нижнем регистре: так он и хранится, и сравнивается.
     */
    public function code(): string
    {
        return $this->code;
    }

    /**
     * Название зоны для человека.
     */
    public function name(): string
    {
        return $this->name;
    }

    /**
     * Граница зоны.
     */
    public function boundary(): Polygon
    {
        return $this->boundary;
    }

    /**
     * Базовая ставка зоны.
     */
    public function baseFee(): Money
    {
        return $this->baseFee;
    }

    /**
     * Участвует ли зона в проверке новых заказов.
     */
    public function isActive(): bool
    {
        return $this->isActive;
    }

    /**
     * Содержит ли граница зоны точку.
     */
    public function contains(Coordinates $point): bool
    {
        return $this->boundary->contains($point);
    }

    /**
     * Площадь зоны в квадратных километрах.
     */
    public function areaSquareKm(): float
    {
        return $this->boundary->areaSquareKm();
    }

    /**
     * Совпадает ли код зоны с указанным без учёта регистра.
     */
    public function hasCode(string $code): bool
    {
        return $this->code === mb_strtolower(trim($code));
    }
}
