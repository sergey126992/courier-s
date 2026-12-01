<?php

declare(strict_types=1);

namespace App\Domain\Order;

/**
 * Статус заказа на доставку (ЧТЗ 5.1).
 *
 * Значения совпадают с ограничением таблицы и с местами Workflow: статус
 * меняется только доменными методами агрегата, напрямую в базе — никогда.
 *
 * Таблица допустимых переходов живёт здесь, потому что это правило данных,
 * а конфигурация Workflow повторяет её для маршрутизации переходов и guards.
 * Расхождение ловится тестом.
 */
enum OrderStatus: string
{
    case Created = 'created';
    case Assigned = 'assigned';
    case Accepted = 'accepted';
    case PickedUp = 'picked_up';
    case Delivered = 'delivered';
    case Closed = 'closed';
    case Cancelled = 'cancelled';
    case Failed = 'failed';

    /**
     * Терминальный статус: из него переходов нет.
     *
     * «Не выполнен» терминальным не считается: заказ возвращается в «создан»
     * для повторного назначения.
     */
    public function isTerminal(): bool
    {
        return self::Closed === $this || self::Cancelled === $this;
    }

    /**
     * Заказ ещё в работе (не закрыт и не отменён).
     */
    public function isActive(): bool
    {
        return !$this->isTerminal();
    }

    /**
     * Допустимые следующие статусы (ЧТЗ 5.2, FR-ORD-122).
     *
     * @return list<self>
     */
    public function targets(): array
    {
        return match ($this) {
            self::Created => [self::Assigned, self::Cancelled],
            self::Assigned => [self::Accepted, self::Cancelled],
            self::Accepted => [self::PickedUp, self::Cancelled],
            // Отмена после забора запрещена (FR-ORD-124).
            self::PickedUp => [self::Delivered, self::Failed],
            self::Delivered => [self::Closed],
            self::Failed => [self::Created],
            self::Closed, self::Cancelled => [],
        };
    }

    /**
     * Разрешён ли переход.
     */
    public function canTransitionTo(self $target): bool
    {
        return \in_array($target, $this->targets(), true);
    }
}
