<?php

declare(strict_types=1);

namespace App\Presentation\Form\Cabinet;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Данные формы создания заказа.
 *
 * Координаты адресов нужны домену для определения зоны и расстояния,
 * поэтому форма спрашивает их явно, а не «угадывает» по адресу.
 */
final class CreateOrderFormData
{
    #[Assert\NotBlank(message: 'error.cabinet.address')]
    public ?string $pickupDistrict = null;

    #[Assert\NotBlank(message: 'error.cabinet.address')]
    public ?string $pickupStreet = null;

    #[Assert\NotBlank(message: 'error.cabinet.address')]
    public ?string $pickupHouse = null;

    #[Assert\NotNull(message: 'error.cabinet.coordinates')]
    #[Assert\Range(min: -90, max: 90, notInRangeMessage: 'error.cabinet.coordinates')]
    public ?float $pickupLatitude = null;

    #[Assert\NotNull(message: 'error.cabinet.coordinates')]
    #[Assert\Range(min: -180, max: 180, notInRangeMessage: 'error.cabinet.coordinates')]
    public ?float $pickupLongitude = null;

    #[Assert\NotBlank(message: 'error.cabinet.address')]
    public ?string $dropoffDistrict = null;

    #[Assert\NotBlank(message: 'error.cabinet.address')]
    public ?string $dropoffStreet = null;

    #[Assert\NotBlank(message: 'error.cabinet.address')]
    public ?string $dropoffHouse = null;

    #[Assert\NotNull(message: 'error.cabinet.coordinates')]
    #[Assert\Range(min: -90, max: 90, notInRangeMessage: 'error.cabinet.coordinates')]
    public ?float $dropoffLatitude = null;

    #[Assert\NotNull(message: 'error.cabinet.coordinates')]
    #[Assert\Range(min: -180, max: 180, notInRangeMessage: 'error.cabinet.coordinates')]
    public ?float $dropoffLongitude = null;

    #[Assert\NotNull(message: 'error.cabinet.weight')]
    #[Assert\Positive(message: 'error.cabinet.weight')]
    public ?int $weightGrams = null;

    #[Assert\NotNull(message: 'error.cabinet.dimensions')]
    #[Assert\Positive(message: 'error.cabinet.dimensions')]
    public ?int $lengthCm = null;

    #[Assert\NotNull(message: 'error.cabinet.dimensions')]
    #[Assert\Positive(message: 'error.cabinet.dimensions')]
    public ?int $widthCm = null;

    #[Assert\NotNull(message: 'error.cabinet.dimensions')]
    #[Assert\Positive(message: 'error.cabinet.dimensions')]
    public ?int $heightCm = null;

    #[Assert\NotNull(message: 'error.cabinet.transport')]
    public ?string $transport = 'on_foot';

    public ?string $lightTransportKind = null;

    public bool $isPaidParking = false;
}
