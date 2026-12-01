<?php

declare(strict_types=1);

namespace App\Application\Outbox\Port;

/**
 * Имя доменного события в терминах контрактов (`order.picked_up` и т.п.).
 *
 * Событие не обязано знать, как его называют снаружи: соответствие задаётся
 * явной картой, поэтому случайное переименование класса не «изобретает» новый тип.
 */
interface EventNameResolver
{
    /**
     * @return array{type: string, version: int, stream: string, aggregate: string}
     */
    public function resolve(object $event): array;
}
