<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Request\Identity;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Установка нового пароля по одноразовому токену из письма.
 */
final readonly class ResetPasswordRequest
{
    public function __construct(
        #[Assert\NotBlank(message: 'error.reset_token.required')]
        public string $token = '',
        #[Assert\NotBlank(message: 'error.password.required')]
        #[Assert\Length(min: 8, max: 72, minMessage: 'error.password.length')]
        public string $password = '',
        #[Assert\NotBlank(message: 'error.password.required')]
        #[Assert\EqualTo(propertyPath: 'password', message: 'error.password.mismatch')]
        public string $passwordConfirm = '',
    ) {
    }
}
