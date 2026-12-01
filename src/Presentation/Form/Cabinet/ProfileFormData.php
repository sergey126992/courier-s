<?php

declare(strict_types=1);

namespace App\Presentation\Form\Cabinet;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Данные формы профиля отправителя.
 */
final class ProfileFormData
{
    #[Assert\NotBlank(message: 'error.cabinet.name')]
    #[Assert\Length(max: 120, maxMessage: 'error.cabinet.name')]
    public ?string $name = null;

    #[Assert\Length(max: 32, maxMessage: 'error.cabinet.phone')]
    public ?string $phone = null;

    #[Assert\Length(max: 120, maxMessage: 'error.cabinet.company')]
    public ?string $company = null;
}
