<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Response\Identity;

use App\Application\Identity\SenderProfile;

/**
 * Представление профиля в ответах API.
 */
final class ProfileResponse
{
    /**
     * @return array<string, mixed>
     */
    public static function from(SenderProfile $profile): array
    {
        return [
            'id' => $profile->id,
            'email' => $profile->email,
            'name' => $profile->name,
            'role' => $profile->role,
            'email_verified' => $profile->emailVerified,
            'phone' => $profile->phone,
            'company' => $profile->company,
            'default_address' => $profile->defaultAddress,
        ];
    }
}
