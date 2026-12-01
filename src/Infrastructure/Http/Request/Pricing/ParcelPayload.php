<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Request\Pricing;

use App\Domain\Pricing\Money;
use App\Domain\Pricing\Parcel;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Посылка в запросе расчёта.
 */
final readonly class ParcelPayload
{
    public function __construct(
        #[Assert\NotNull(message: 'error.parcel.weight_required')]
        #[Assert\Type(type: 'integer', message: 'error.parcel.weight_type')]
        #[Assert\Positive(message: 'error.parcel.weight_positive')]
        public ?int $weight_grams = null,
        #[Assert\NotNull(message: 'error.parcel.dimensions_required')]
        #[Assert\Valid]
        public ?DimensionsPayload $dimensions = null,
        #[Assert\Valid]
        public ?MoneyPayload $declared_value = null,
    ) {
    }

    /**
     * Доменная посылка из проверенных данных запроса.
     *
     * Метод вызывается только после валидации: значения обязательны
     * по ограничениям полей.
     */
    public function toDomain(): Parcel
    {
        \assert(null !== $this->weight_grams);
        \assert(null !== $this->dimensions);
        \assert(null !== $this->dimensions->length);
        \assert(null !== $this->dimensions->width);
        \assert(null !== $this->dimensions->height);

        $declared = $this->declared_value;

        return new Parcel(
            $this->weight_grams,
            $this->dimensions->length,
            $this->dimensions->width,
            $this->dimensions->height,
            null === $declared || null === $declared->amount
                ? null
                : Money::fromMinor($declared->amount, $declared->currency),
        );
    }
}
