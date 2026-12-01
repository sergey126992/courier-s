<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Request\Identity;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Данные регистрации отправителя.
 *
 * Тексты ошибок — ключи переводов: сообщения собирает слой представления.
 */
final readonly class RegisterRequest
{
    public function __construct(
        #[Assert\NotBlank(message: 'error.email.required')]
        #[Assert\Email(message: 'error.email.invalid')]
        #[Assert\Length(max: 180, maxMessage: 'error.email.length')]
        public string $email = '',
        #[Assert\NotBlank(message: 'error.password.required')]
        #[Assert\Length(min: 8, max: 72, minMessage: 'error.password.length')]
        public string $password = '',
        #[Assert\NotBlank(message: 'error.password.required')]
        #[Assert\EqualTo(propertyPath: 'password', message: 'error.password.mismatch')]
        public string $passwordConfirm = '',
        #[Assert\NotBlank(message: 'error.name.required')]
        #[Assert\Length(max: 120, maxMessage: 'error.name.length')]
        public string $name = '',
        #[Assert\Length(max: 32, maxMessage: 'error.phone.length')]
        public ?string $phone = null,
        #[Assert\Length(max: 160, maxMessage: 'error.company.length')]
        public ?string $company = null,
    ) {
    }
}
