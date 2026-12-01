<?php

declare(strict_types=1);

namespace App\Presentation\Form\Cabinet;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Данные формы расчёта стоимости.
 *
 * DTO без логики: формат проверяет валидатор, домен — свои правила
 * (вес, радиус, транспорт). Форма ничего не сохраняет.
 */
final class EstimateFormData
{
    #[Assert\NotNull(message: 'error.cabinet.transport')]
    public ?string $transport = 'on_foot';

    public ?string $lightTransportKind = null;

    #[Assert\NotNull(message: 'error.cabinet.distance')]
    #[Assert\Positive(message: 'error.cabinet.distance')]
    public ?float $distanceKm = null;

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

    public bool $isPaidParking = false;
}
