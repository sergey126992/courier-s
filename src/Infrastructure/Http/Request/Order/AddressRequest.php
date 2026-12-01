<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Request\Order;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Адрес забора или доставки в запросе создания заказа (ЧТЗ 8.2).
 *
 * Координаты проверяются здесь же: вне диапазона или с точностью выше шести
 * знаков доменный объект координат уже не создастся, поэтому клиент получает
 * 422 с указанием поля, а не внутреннюю ошибку.
 */
final readonly class AddressRequest
{
    private const int MAX_DECIMALS = 6;

    public function __construct(
        #[Assert\NotBlank(message: 'error.address.district')]
        public string $district = '',
        #[Assert\NotBlank(message: 'error.address.street')]
        public string $street = '',
        #[Assert\NotBlank(message: 'error.address.house')]
        public string $house = '',
        #[Assert\NotNull(message: 'error.coordinates.required')]
        #[Assert\Range(min: -90, max: 90, notInRangeMessage: 'error.coordinates.latitude')]
        public ?float $latitude = null,
        #[Assert\NotNull(message: 'error.coordinates.required')]
        #[Assert\Range(min: -180, max: 180, notInRangeMessage: 'error.coordinates.longitude')]
        public ?float $longitude = null,
    ) {
    }

    /**
     * Точность координат: не более шести знаков после запятой (FR-GEO-112).
     */
    #[Assert\Callback]
    public function validatePrecision(ExecutionContextInterface $context): void
    {
        foreach (['latitude' => $this->latitude, 'longitude' => $this->longitude] as $field => $value) {
            if (null === $value) {
                continue;
            }

            if (abs($value - round($value, self::MAX_DECIMALS)) > 1e-9) {
                $context->buildViolation('error.coordinates.precision')
                    ->atPath($field)
                    ->addViolation();
            }
        }
    }
}
