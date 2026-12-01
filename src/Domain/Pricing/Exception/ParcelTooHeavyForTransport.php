<?php

declare(strict_types=1);

namespace App\Domain\Pricing\Exception;

use App\Domain\Exception\DomainException;
use App\Domain\Exception\ProblemDetailsProvider;
use App\Domain\Identity\TransportType;

/**
 * Посылка тяжелее допустимого для выбранного транспорта.
 */
final class ParcelTooHeavyForTransport extends DomainException implements ProblemDetailsProvider
{
    private function __construct(
        string $message,
        private readonly int $maxWeightGrams,
        private readonly TransportType $transport,
    ) {
        parent::__construct($message, 'PARCEL_TOO_HEAVY_FOR_TRANSPORT');
    }

    public static function forParcel(TransportType $transport, int $maxWeightGrams): self
    {
        return new self(
            \sprintf(
                'Посылка тяжелее допустимого для транспорта «%s»: максимум %d г.',
                $transport->value,
                $maxWeightGrams,
            ),
            $maxWeightGrams,
            $transport,
        );
    }

    /**
     * Предельный вес транспорта в граммах.
     */
    /**
     * Ошибка относится к весу посылки: клиент получает предел и транспорт.
     *
     * @return array{field: string, details: array<string, mixed>}
     */
    public function problemDetails(): array
    {
        return [
            'field' => 'parcel.weight_grams',
            'details' => [
                'max_weight_grams' => $this->maxWeightGrams,
                'transport' => $this->transport->value,
            ],
        ];
    }

    /**
     * Предельный вес транспорта в граммах.
     */
    public function maxWeightGrams(): int
    {
        return $this->maxWeightGrams;
    }

    /**
     * Тип транспорта, для которого вес превышен.
     */
    public function transport(): TransportType
    {
        return $this->transport;
    }
}
