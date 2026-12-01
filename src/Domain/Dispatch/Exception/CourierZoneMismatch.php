<?php

declare(strict_types=1);

namespace App\Domain\Dispatch\Exception;

use App\Domain\Exception\DomainException;
use App\Domain\Exception\ProblemDetailsProvider;

/**
 * Смена курьера ограничена другой зоной (FR-DSP-114, FR-DSP-136).
 */
final class CourierZoneMismatch extends DomainException implements ProblemDetailsProvider
{
    private function __construct(
        string $message,
        private readonly string $orderZone,
        private readonly string $shiftZone,
    ) {
        parent::__construct($message, 'COURIER_ZONE_MISMATCH');
    }

    public static function because(string $orderZone, string $shiftZone): self
    {
        return new self(
            \sprintf('Смена курьера ограничена зоной «%s», а заказ из зоны «%s».', $shiftZone, $orderZone),
            $orderZone,
            $shiftZone,
        );
    }

    /**
     * @return array{field: string, details: array<string, mixed>}
     */
    public function problemDetails(): array
    {
        return [
            'field' => 'courier_id',
            'details' => ['order_zone' => $this->orderZone, 'shift_zone' => $this->shiftZone],
        ];
    }
}
