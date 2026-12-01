<?php

declare(strict_types=1);

namespace App\Application\Order\Port;

use App\Domain\Order\Order;

/**
 * Порт хранилища заказов.
 *
 * Репозиторий не открывает и не коммитит транзакцию: граница транзакции —
 * в сценарии, поэтому репозиторий только читает и сохраняет (ADR-0002).
 */
interface OrderRepository
{
    /**
     * Новый идентификатор заказа.
     *
     * Идентификатор выдаёт инфраструктура: домен и сценарии не знают,
     * что это UUID, и не зависят от библиотеки генерации.
     */
    public function nextIdentity(): string;

    public function findById(string $id): ?Order;

    /**
     * @throws \App\Domain\Order\Exception\OrderNotFound заказ не найден
     */
    public function get(string $id): Order;

    public function save(Order $order): void;
}
