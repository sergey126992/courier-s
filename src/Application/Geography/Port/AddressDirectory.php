<?php

declare(strict_types=1);

namespace App\Application\Geography\Port;

/**
 * Справочник адресов для подсказок в форме заказа.
 *
 * TODO(пункт 32/33): подключить справочник адресов. Пока порт отвечает
 * «справочник недоступен», и интерфейс честно сообщает об этом, а не молчит.
 */
interface AddressDirectory
{
    public function isAvailable(): bool;

    /**
     * @return list<array{value: string, label: string}>
     */
    public function search(string $query, int $limit = 5): array;
}
