<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Request\Identity;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Частичное изменение профиля.
 *
 * Роль через профиль не меняется: поле принимается только для того,
 * чтобы явно отклонять такие попытки понятной ошибкой.
 */
final readonly class UpdateProfileRequest
{
    /**
     * @param array<string, mixed>|null $defaultAddress
     */
    public function __construct(
        #[Assert\NotBlank(message: 'error.name.required')]
        #[Assert\Length(max: 120, maxMessage: 'error.name.length')]
        public string $name = '',
        #[Assert\Length(max: 32, maxMessage: 'error.phone.length')]
        public ?string $phone = null,
        #[Assert\Length(max: 160, maxMessage: 'error.company.length')]
        public ?string $company = null,
        #[Assert\Type(type: 'array', message: 'error.address.type')]
        public ?array $defaultAddress = null,
        #[Assert\IsNull(message: 'error.role.forbidden')]
        public ?string $role = null,
    ) {
    }
}
