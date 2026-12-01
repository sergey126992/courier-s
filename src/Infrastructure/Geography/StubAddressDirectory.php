<?php

declare(strict_types=1);

namespace App\Infrastructure\Geography;

use App\Application\Geography\Port\AddressDirectory;

/**
 * Заглушка справочника адресов: подсказок нет, и это видно пользователю.
 */
final readonly class StubAddressDirectory implements AddressDirectory
{
    public function isAvailable(): bool
    {
        return false;
    }

    public function search(string $query, int $limit = 5): array
    {
        return [];
    }
}
