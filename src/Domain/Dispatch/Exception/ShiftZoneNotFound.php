<?php

declare(strict_types=1);

namespace App\Domain\Dispatch\Exception;

use App\Domain\Exception\DomainException;
use App\Domain\Exception\ProblemDetailsProvider;

/**
 * Смена ограничена зоной, которой нет в справочнике.
 *
 * Зона смены необязательна (FR-DSP-101), но если клиент её указал, она должна
 * существовать: иначе подбор молча не нашёл бы ни одного заказа.
 */
final class ShiftZoneNotFound extends DomainException implements ProblemDetailsProvider
{
    private function __construct(
        string $message,
        private readonly string $zoneCode,
    ) {
        parent::__construct($message, 'SHIFT_ZONE_NOT_FOUND');
    }

    public static function withCode(string $zoneCode): self
    {
        return new self(\sprintf('Зона «%s» не найдена.', $zoneCode), $zoneCode);
    }

    /**
     * @return array{field: string, details: array<string, mixed>}
     */
    public function problemDetails(): array
    {
        return ['field' => 'zone', 'details' => ['zone' => $this->zoneCode]];
    }
}
