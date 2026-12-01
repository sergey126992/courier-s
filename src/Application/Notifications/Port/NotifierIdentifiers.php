<?php

declare(strict_types=1);

namespace App\Application\Notifications\Port;

use App\Domain\Notifications\Exception\NotifierIdentityMissing;

/**
 * Числовые псевдоидентификаторы сущностей для сервиса оповещений.
 *
 * Контракты событий (`courier/contracts/notifications/*.v1.json`) описывают
 * идентификаторы заказа, отправителя, курьера и назначения целыми числами:
 * сервис оповещений разбирает `int64` и хранит свои числовые ключи. Порт
 * переводит идентификаторы проекта (UUID) в стабильные числовые значения,
 * которые не меняются между событиями одной сущности.
 */
interface NotifierIdentifiers
{
    /**
     * @throws NotifierIdentityMissing если у пользователя нет псевдоидентификатора
     */
    public function forUser(string $userId): int;

    /**
     * @throws NotifierIdentityMissing если у заказа нет псевдоидентификатора
     */
    public function forOrder(string $orderId): int;

    /**
     * @throws NotifierIdentityMissing если у назначения нет псевдоидентификатора
     */
    public function forAssignment(string $assignmentId): int;

    /**
     * Обратный поиск: UUID заказа по числовому псевдоидентификатору.
     *
     * Нужен обратным событиям сервиса оповещений: в них приходит число,
     * а проекция хранит UUID заказа. `null` — заказа с таким числом нет.
     */
    public function orderUuid(int $notifierOrderId): ?string;
}
