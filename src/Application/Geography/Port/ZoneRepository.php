<?php

declare(strict_types=1);

namespace App\Application\Geography\Port;

use App\Application\Geography\ZoneView;
use App\Domain\Geography\Zone;

/**
 * Порт хранилища зон обслуживания.
 *
 * Чтение разделено намеренно: проверке адреса нужны доменные зоны,
 * а интерфейсу — read-модель с районами, одним запросом и без ленивых связей.
 */
interface ZoneRepository
{
    /**
     * Действующие зоны в детерминированном порядке (по коду).
     *
     * @return list<Zone>
     */
    public function findActive(): array;

    /**
     * Все зоны, включая деактивированные: история остаётся видимой.
     *
     * @return list<ZoneView>
     */
    public function readAll(): array;
}
