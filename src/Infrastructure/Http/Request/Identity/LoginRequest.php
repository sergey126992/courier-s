<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Request\Identity;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Данные входа.
 */
final readonly class LoginRequest
{
    public function __construct(
        #[Assert\NotBlank(message: 'error.email.required')]
        #[Assert\Email(message: 'error.email.invalid')]
        public string $email = '',
        #[Assert\NotBlank(message: 'error.password.required')]
        public string $password = '',
    ) {
    }
}
