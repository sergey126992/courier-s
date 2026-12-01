<?php

declare(strict_types=1);

namespace App\Domain\Dispatch\Exception;

use App\Domain\Exception\DomainException;
use App\Domain\Exception\ProblemDetailsProvider;

/**
 * Транспорт курьера не совпадает с транспортом заказа (FR-DSP-113, FR-DSP-136).
 */
final class CourierTransportMismatch extends DomainException implements ProblemDetailsProvider
{
    private function __construct(
        string $message,
        private readonly string $required,
        private readonly string $actual,
    ) {
        parent::__construct($message, 'COURIER_TRANSPORT_MISMATCH');
    }

    public static function forCourier(string $required, string $actual): self
    {
        return new self(
            \sprintf('Курьер работает на транспорте «%s», а заказ требует «%s».', $actual, $required),
            $required,
            $actual,
        );
    }

    /**
     * @return array{field: string, details: array<string, mixed>}
     */
    public function problemDetails(): array
    {
        return [
            'field' => 'courier_id',
            'details' => ['required_transport' => $this->required, 'courier_transport' => $this->actual],
        ];
    }
}
